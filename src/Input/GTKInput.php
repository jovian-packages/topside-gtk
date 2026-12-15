<?php

namespace Jovian\UIToolkits\GTK\Input;

use WeakMap;
use GdkScrollUnit;
use GtkGestureClick;
use GtkEventController;
use GtkIMMulticontext;
use GtkPropagationPhase;
use GtkEventControllerKey;
use GtkEventControllerMotion;
use GtkEventControllerScroll;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerSink;
use Surface\Contracts\Input\KeyboardSink;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\WatchesPointers;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Windowing\NativeWindow;
use Jovian\UIToolkits\GTK\Windowing\GTKWindow;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/**
 * GTK's input driver. Event controllers in the capture phase see each key on the window and each
 * pointer event on its content before any widget does, and never claim one. Text is composed by an
 * input method context the keys are handed to while text entry is on. GTK reads no game controllers.
 */
class GTKInput implements WatchesKeyboards, WatchesPointers
{
    /**
     * @var array<int, array{window: GTKWindow, keyboard: ?KeyboardSink, pointer: ?PointerSink, keys: list<GtkEventController>, mouse: list<GtkEventController>, im: ?GtkIMMulticontext, text: bool}>
     *      by window object id
     */
    protected array $watched = [];

    /** @var WeakMap<GTKWindow, true> the windows whose focus the input method follows */
    protected WeakMap $following;

    public function __construct(
        protected GTKWindowBridge $bridge,
    ) {
        $this->following = new WeakMap();
    }

    public function watchKeyboard(?NativeWindow $window, KeyboardSink $sink): bool
    {
        $id = $this->entry($window, 'keys');
        $gtk = $id ? $this->watched[$id]['window']->gtkWindow() : null;

        if($gtk && is_null($this->watched[$id]['keyboard']))
        {
            $controller = GtkEventControllerKey::new();
            $controller->setPropagationPhase(GtkPropagationPhase::CAPTURE);
            g_signal_connect($controller, 'key-pressed', fn(GtkEventControllerKey $from, int $keyval, int $keycode, int $state): bool => $this->key($id, $from, $keyval, $keycode, $state, true));
            g_signal_connect($controller, 'key-released', fn(GtkEventControllerKey $from, int $keyval, int $keycode, int $state) => $this->key($id, $from, $keyval, $keycode, $state, false));
            $gtk->addController($controller);
            $this->watched[$id]['keys'] = [$controller];
        }

        if($gtk)
        {
            $this->watched[$id]['keyboard'] = $sink;
        }

        return !is_null($gtk);
    }

    public function unwatchKeyboard(?NativeWindow $window): void
    {
        $id = $this->known($window);

        if($id)
        {
            $this->textEntry($window, false);
            $this->watched[$id]['text'] = false;

            foreach($this->watched[$id]['keys'] as $controller)
            {
                $this->watched[$id]['window']->gtkWindow()?->removeController($controller);
            }

            $this->watched[$id]['keys'] = [];
            $this->watched[$id]['keyboard'] = null;
            $this->forget($id);
        }
    }

    /**
     * Has an input method context compose the keys the window gets while text entry is on, and hand
     * the sink what it commits. On macOS a press's own text is used instead: GTK's Quartz input
     * context works through GTK's own text widgets' handling of a key, which a controller watching
     * the window does not repeat, and its commits there lag a key behind (measured, GTK 4 on macOS).
     */
    public function textEntry(?NativeWindow $window, bool $on): bool
    {
        $id = $this->known($window);
        $results = $id && !is_null($this->watched[$id]['keyboard']);

        if($results)
        {
            $this->watched[$id]['text'] = $on;
        }

        if($results && $on && is_null($this->watched[$id]['im']) && (PHP_OS_FAMILY != 'Darwin'))
        {
            $im = GtkIMMulticontext::new();
            $im->setClientWidget($this->watched[$id]['window']->gtkWindow());
            g_signal_connect($im, 'commit', fn(GtkIMMulticontext $from, string $text) => $this->watched[$id]['keyboard']?->text($text));
            $this->watched[$id]['im'] = $im;
            $this->followFocus($this->watched[$id]['window']);

            // An input method composes for a window that has the keyboard; it is told as the focus moves.
            if($this->watched[$id]['window']->focused())
            {
                $im->focusIn();
            }
        }
        elseif($results && !$on && $this->watched[$id]['im'])
        {
            $this->watched[$id]['im']->focusOut();
            $this->watched[$id]['im']->setClientWidget(null);
            $this->watched[$id]['im'] = null;
        }

        return $results;
    }

    public function watchPointer(?NativeWindow $window, PointerSink $sink): bool
    {
        $id = $this->entry($window, 'mouse');
        // The content is read once, as the pointer is watched. A window whose child is replaced later
        // keeps its controllers on the old child, so it is unwatched and watched again to follow it.
        $content = $id ? $this->watched[$id]['window']->content() : null;

        if($content && ($this->watched[$id]['mouse'] === []))
        {
            $motion = GtkEventControllerMotion::new();
            g_signal_connect($motion, 'motion', fn(GtkEventControllerMotion $from, float $x, float $y) => $this->watched[$id]['pointer']?->moved($x, $y));

            $scroll = GtkEventControllerScroll::new(GTK_EVENT_CONTROLLER_SCROLL_BOTH_AXES);
            g_signal_connect($scroll, 'scroll', fn(GtkEventControllerScroll $from, float $dx, float $dy): bool => $this->scroll($id, $from, $dx, $dy));

            $controllers = [$motion, $scroll];

            // A click gesture follows one button at a time, and a second button pressed during it ends
            // it with no release (gtkgesturesingle.c:211-214), so each button has a gesture of its own.
            // GTK's buttons are X's numbers: 1 left, 2 middle, 3 right, 8 back, 9 forward.
            foreach([1 => PointerButton::LEFT, 2 => PointerButton::MIDDLE, 3 => PointerButton::RIGHT, 8 => PointerButton::BACK, 9 => PointerButton::FORWARD] as $number => $button)
            {
                $click = GtkGestureClick::new();
                $click->setButton($number);
                g_signal_connect($click, 'pressed', fn(GtkGestureClick $from, int $presses, float $x, float $y) => $this->button($id, $button, $x, $y, true));
                g_signal_connect($click, 'released', fn(GtkGestureClick $from, int $presses, float $x, float $y) => $this->button($id, $button, $x, $y, false));

                // A gesture a widget claimed, or a grab ended, is cancelled with no release: the button
                // is let go where the pointer last was.
                g_signal_connect($click, 'cancel', fn(GtkGestureClick $from, mixed ...$sequence) => $this->watched[$id]['pointer']?->button($button, false));
                $controllers[] = $click;
            }

            foreach($controllers as $controller)
            {
                $controller->setPropagationPhase(GtkPropagationPhase::CAPTURE);
                $content->addController($controller);
            }

            $this->watched[$id]['mouse'] = $controllers;
        }

        if($content)
        {
            $this->watched[$id]['pointer'] = $sink;
        }

        return !is_null($content);
    }

    public function unwatchPointer(?NativeWindow $window): void
    {
        $id = $this->known($window);

        if($id)
        {
            foreach($this->watched[$id]['mouse'] as $controller)
            {
                $controller->getWidget()?->removeController($controller);
            }

            $this->watched[$id]['mouse'] = [];
            $this->watched[$id]['pointer'] = null;
            $this->forget($id);
        }
    }

    /**
     * The entry of a window this package made and that is up, made the first time; 0, with the reason
     * logged, for anything else.
     */
    protected function entry(?NativeWindow $window, string $device): int
    {
        $up = ($window instanceof GTKWindow) && ($window->bridge() === $this->bridge) && !is_null($window->gtkWindow());
        $id = $up ? spl_object_id($window) : 0;

        if($up)
        {
            $this->watched[$id] ??= ['window' => $window, 'keyboard' => null, 'pointer' => null, 'keys' => [], 'mouse' => [], 'im' => null, 'text' => false];
        }
        else
        {
            $this->bridge->logFailure(is_null($window)
                ? "GTK did not watch the machine's {$device}: GTK reports them only for its own windows."
                : "GTK did not watch the {$device} of window [{$window->name()}]: it is not an open or staged GTK window.");
        }

        return $id;
    }

    protected function known(?NativeWindow $window): int
    {
        $id = is_null($window) ? 0 : spl_object_id($window);

        return isset($this->watched[$id]) ? $id : 0;
    }

    protected function forget(int $id): void
    {
        if(is_null($this->watched[$id]['keyboard']) && is_null($this->watched[$id]['pointer']))
        {
            unset($this->watched[$id]);
        }
    }

    /**
     * GTK's keycode is the platform's: macOS's key code on macOS, the X key code, the kernel's code plus
     * 8, on X11 and Wayland. While text entry is on, a press is handed to the input method too. The key
     * goes on to the window's widgets either way.
     *
     * GTK on macOS queues a null key, keyval GDK_KEY_VoidSymbol and keycode 0, when text arrives outside
     * a key it is handling, for its input method to commit that text again (gdkmacossurface.c:798-823,
     * gtkimcontextquartz.c:190-194). It is no key, and the text was committed with the key that typed
     * it, so it is passed over.
     */
    protected function key(int $id, GtkEventControllerKey $from, int $keyval, int $keycode, int $state, bool $down): bool
    {
        // GDK_KEY_VoidSymbol, gdkkeysyms.h.
        if($keyval == 0xffffff)
        {
            return false;
        }

        $keyboard = $this->watched[$id]['keyboard'] ?? null;
        $key = (PHP_OS_FAMILY == 'Darwin') ? Key::fromDarwin($keycode) : Key::fromLinux($keycode - 8);
        $im = $this->watched[$id]['im'] ?? null;
        $event = $im ? $from->getCurrentEvent() : null;

        if($keyboard && $key)
        {
            $keyboard->key($key, $down, new Modifiers(
                ($state & GDK_SHIFT_MASK) != 0,
                ($state & GDK_CONTROL_MASK) != 0,
                ($state & GDK_ALT_MASK) != 0,
                ($state & (GDK_META_MASK | GDK_SUPER_MASK)) != 0,
            ));
        }

        if($im && $event)
        {
            $im->filterKeypress($event);
        }

        // On macOS a press's text is the character GTK's keymap gave its key on the layout in use; a
        // press with Control or Command is a shortcut, which types nothing.
        $shortcut = ($state & (GDK_CONTROL_MASK | GDK_META_MASK | GDK_SUPER_MASK)) != 0;
        $codepoint = ($keyboard && $down && !$shortcut && ($this->watched[$id]['text'] ?? false) && !$im) ? gdk_keyval_to_unicode($keyval) : 0;
        $text = ($codepoint > 0) ? mb_chr($codepoint, 'UTF-8') : false;

        if(is_string($text))
        {
            $keyboard->text($text);
        }

        return false;
    }

    protected function button(int $id, PointerButton $button, float $x, float $y, bool $down): void
    {
        $pointer = $this->watched[$id]['pointer'] ?? null;
        $pointer?->moved($x, $y);
        $pointer?->button($button, $down);
    }

    /**
     * Has the window's input method told when the window gains and loses the keyboard, while it has one.
     */
    protected function followFocus(GTKWindow $window): void
    {
        if(!isset($this->following[$window]))
        {
            $this->following[$window] = true;
            $window->onFocusChanged(function(bool $focused) use ($window): void {
                $im = $this->watched[spl_object_id($window)]['im'] ?? null;

                if($im && $focused)
                {
                    $im->focusIn();
                }
                elseif($im)
                {
                    $im->focusOut();
                }
            });
        }
    }

    /**
     * GTK's dy is positive scrolling down, toward the person, so it is negated; a wheel's unit is a
     * notch, a touchpad's a point.
     */
    protected function scroll(int $id, GtkEventControllerScroll $from, float $dx, float $dy): bool
    {
        $this->watched[$id]['pointer']?->scrolled($dx, -$dy, $from->getUnit() == GdkScrollUnit::SURFACE);

        return false;
    }
}
