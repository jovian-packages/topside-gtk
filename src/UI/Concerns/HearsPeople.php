<?php

namespace Jovian\UIToolkits\GTK\UI\Concerns;

use GdkScrollUnit;
use GtkEventController;
use GtkEventControllerKey;
use GtkEventControllerMotion;
use GtkEventControllerScroll;
use GtkGestureClick;
use GtkIMMulticontext;
use GtkWidget;
use GtkWindow;
use Jovian\UIToolkits\GTK\Input\EditingKeys;
use Jovian\UIToolkits\GTK\Input\FocusFollower;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitAPI;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\UI\TextCommand;
use WeakMap;
use WeakReference;

/**
 * What a person does on a canvas's widget, through event controllers on it: the pointer, the wheel, the
 * keys, and the keyboard focus. A canvas is given only what it listens for.
 */
trait HearsPeople
{
    /** @var WeakMap<GtkWidget, WeakReference<self>>|null the canvas of each widget */
    private static ?WeakMap $canvases = null;

    /** @var list<GtkEventController> */
    private array $pointerControllers = [];

    /** @var list<GtkEventController> */
    private array $keyControllers = [];

    /** Composes text from the keys, while text is listened for. */
    private ?GtkIMMulticontext $composer = null;

    /** @var array{float, float} where the pointer last was, since a wheel's own report does not say */
    private array $pointerAt = [0.0, 0.0];

    /** What the pointer looks like and what its tooltip says, as GTK was last told. */
    private ?string $shownCursor = null;

    private ?string $shownTooltip = null;

    /** Whether a press on the canvas is listened for: it takes the focus from one that is not. */
    private bool $hearsPresses = false;

    /**
     * The canvas a widget is of, or null.
     */
    public static function ofWidget(?GtkWidget $widget): ?static
    {
        return is_null($widget) ? null : (self::$canvases[$widget] ?? null)?->get();
    }

    /**
     * Gives the canvas a command chosen from a menu, which GTK sends to no widget of ours by itself.
     */
    public function command(TextCommand $command): bool
    {
        return $this->textCommanded($command);
    }

    protected function applyListening(array $events): void
    {
        self::$canvases ??= new WeakMap();
        self::$canvases[$this->widget] = WeakReference::create($this);
        $wants = static fn (CanvasEvent ...$any): bool => array_any($any, static fn (CanvasEvent $event): bool => in_array($event, $events, true));

        $this->hearsPresses = $wants(CanvasEvent::PRESS, CanvasEvent::RELEASE, CanvasEvent::MOVE);
        $this->listenToPointer($wants(CanvasEvent::SCROLL));
        $this->listenToKeys($wants(CanvasEvent::KEY_PRESS, CanvasEvent::KEY_RELEASE, CanvasEvent::TEXT, CanvasEvent::COMMAND), $wants(CanvasEvent::TEXT));
    }

    private function listenToPointer(bool $scrolls): void
    {
        $this->dropControllers($this->pointerControllers);

        $motion = GtkEventControllerMotion::new();
        g_signal_connect($motion, 'enter', function (GtkEventControllerMotion $from, float $x, float $y): void {
            $this->pointerAt = [$x, $y];
            $this->showArea($x, $y);
            $this->pointerEntered($x, $y, $this->modifiersOf($from));
        });
        g_signal_connect($motion, 'motion', function (GtkEventControllerMotion $from, float $x, float $y): void {
            $this->pointerAt = [$x, $y];
            $this->showArea($x, $y);
            $this->pointerMoved($x, $y, $this->modifiersOf($from));
        });
        g_signal_connect($motion, 'leave', function (GtkEventControllerMotion $from): void {
            $this->pointerLeft(...[...$this->pointerAt, $this->modifiersOf($from)]);
        });
        $this->pointerControllers = [$motion];

        // A click gesture follows one button, and a second button pressed during it ends it with no release:
        // each has a gesture of its own. GTK's buttons are X's numbers.
        foreach ([1 => PointerButton::LEFT, 2 => PointerButton::MIDDLE, 3 => PointerButton::RIGHT, 8 => PointerButton::BACK, 9 => PointerButton::FORWARD] as $number => $button) {
            $click = GtkGestureClick::new();
            $click->setButton($number);
            g_signal_connect($click, 'pressed', function (GtkGestureClick $from, int $clicks, float $x, float $y) use ($button): void {
                $this->pointerAt = [$x, $y];

                if ($button === PointerButton::LEFT && $this->takesFocus() && !$this->hasFocus()) {
                    $this->widget->grabFocus();
                }

                if ($this->hearsPresses && $this->pointerPressed($button, $x, $y, $clicks, $this->modifiersOf($from))) {
                    $from->setState(\GtkEventSequenceState::CLAIMED);
                }
            });
            g_signal_connect($click, 'released', function (GtkGestureClick $from, int $clicks, float $x, float $y) use ($button): void {
                $this->pointerReleased($button, $x, $y, $this->modifiersOf($from));
            });
            // One that something else claimed is cancelled with no release: the button is let go of where the
            // pointer last was.
            g_signal_connect($click, 'cancel', function (GtkGestureClick $from) use ($button): void {
                $this->pointerReleased($button, ...[...$this->pointerAt, $this->modifiersOf($from)]);
            });
            $this->pointerControllers[] = $click;
        }

        if ($scrolls) {
            // GTK's distance down is positive, and topside's away from the person is.
            $scroll = GtkEventControllerScroll::new(GTK_EVENT_CONTROLLER_SCROLL_BOTH_AXES);
            g_signal_connect($scroll, 'scroll', fn (GtkEventControllerScroll $from, float $dx, float $dy): bool => $this->pointerScrolled(
                $dx, -$dy, $from->getUnit() === GdkScrollUnit::SURFACE, ...[...$this->pointerAt, $this->modifiersOf($from)],
            ));
            $this->pointerControllers[] = $scroll;
        }

        $this->addControllers($this->pointerControllers);
    }

    private function listenToKeys(bool $listen, bool $composes): void
    {
        $this->dropControllers($this->keyControllers);
        $this->composer?->setClientWidget(null);
        $this->composer = null;

        if (!$listen) {
            return;
        }

        $keys = GtkEventControllerKey::new();
        g_signal_connect($keys, 'key-pressed', fn (GtkEventControllerKey $from, int $keyval, int $keycode, int $state): bool => $this->keyDown($from, $keyval, $keycode, $state));
        g_signal_connect($keys, 'key-released', function (GtkEventControllerKey $from, int $keyval, int $keycode, int $state): void {
            $key = $this->keyOf($keycode);

            if (!is_null($key)) {
                $this->keyReleased($key, $this->modifiers($state));
            }
        });
        $this->keyControllers = [$keys];
        $this->addControllers($this->keyControllers);

        // GTK's input method for macOS works through its own text widgets alone: a key's own text is used there.
        if ($composes && PHP_OS_FAMILY !== 'Darwin') {
            $this->composer = GtkIMMulticontext::new();
            $this->composer->setClientWidget($this->widget);
            g_signal_connect($this->composer, 'commit', function (GtkIMMulticontext $from, string $text): void {
                $this->textCommitted($text);
            });

            if ($this->focused()) {
                $this->composer->focusIn();
            }
        }
    }

    /**
     * The key is posted first, then what it means: its text, once it is composed, or a command. A key that
     * gave nothing goes on to the window, which has the menu's shortcuts and moves the focus with Tab.
     */
    private function keyDown(GtkEventControllerKey $from, int $keyval, int $keycode, int $state): bool
    {
        // GDK_KEY_VoidSymbol: text GTK queues outside a key on macOS.
        if ($keyval === 0xffffff) {
            return false;
        }

        $modifiers = $this->modifiers($state);
        $isMac = PHP_OS_FAMILY === 'Darwin';
        $primary = $isMac ? $modifiers->meta : $modifiers->control;
        $key = $this->keyOf($keycode);
        $isTab = in_array($keyval, [0xff09, 0xfe20], true);

        if ($isTab && !$this->takesTab()) {
            return false;
        }

        $taken = !is_null($key) && $this->keyPressed($key, $modifiers);
        $event = $from->getCurrentEvent();

        if (!is_null($this->composer) && !is_null($event) && $this->composer->filterKeypress($event)) {
            return true;
        }

        $command = EditingKeys::command($keyval, $modifiers->shift, $isMac ? $modifiers->alt : $modifiers->control, $primary);

        if (!is_null($command)) {
            return $this->textCommanded(...$command) || $taken;
        }

        if ($primary || $modifiers->control || $modifiers->meta) {
            return false;
        }

        $codepoint = is_null($this->composer) ? gdk_keyval_to_unicode($keyval) : 0;

        return ($codepoint >= 0x20 && $this->textCommitted((string) mb_chr($codepoint, 'UTF-8'))) || $taken;
    }

    protected function applyFocusable(bool $focusable): void
    {
        g_object_set_property($this->widget, 'focusable', $focusable);

        if ($focusable) {
            FocusFollower::follow($this->widget, function (bool $hasFocus): void {
                $hasFocus ? $this->composer?->focusIn() : $this->composer?->focusOut();
                $this->focusChanged($hasFocus);
            });
        } else {
            FocusFollower::forget($this->widget);
        }

        // A press gives it the focus, whether or not presses are listened for.
        if ($focusable && $this->pointerControllers === []) {
            $this->listenToPointer(false);
        }
    }

    protected function applyFocus(bool $focus): bool
    {
        if ($focus && !$this->hasFocus()) {
            $this->widget->grabFocus();
        } elseif (!$focus && $this->hasFocus()) {
            $this->widget->getRoot()?->setFocus(null);
        }

        return $focus === $this->hasFocus();
    }

    /**
     * Whether the window's keyboard goes to the canvas, also while another window has it.
     */
    private function hasFocus(): bool
    {
        return $this->widget->getRoot()?->getFocus() === $this->widget;
    }

    protected function applyCursors(array $cursors): void
    {
        $this->showArea(...$this->pointerAt);
    }

    protected function applyTooltips(array $tooltips): void
    {
        $this->showArea(...$this->pointerAt);
    }

    /**
     * Gives the widget the cursor and the tooltip of the area the pointer is in: GTK has one of each for a
     * widget. Of areas inside one another the smallest has its way, and the style's are under them all.
     */
    private function showArea(float $x, float $y): void
    {
        $in = static fn (CanvasCursor|CanvasTooltip $area): bool => $x >= $area->rect->x && $x < $area->rect->x + $area->rect->width
            && $y >= $area->rect->y && $y < $area->rect->y + $area->rect->height;
        $under = array_values(array_filter($this->cursors(), $in));
        usort($under, static fn (CanvasCursor $one, CanvasCursor $other): int => ($one->rect->width * $one->rect->height) <=> ($other->rect->width * $other->rect->height));

        $cursor = GTKToolkitAPI::cursorName(($under[0] ?? null)?->cursor ?? $this->style()->cursor);

        if ($cursor !== $this->shownCursor) {
            $this->shownCursor = $cursor;
            $this->widget->setCursorFromName($cursor);
        }

        $tooltip = $this->tooltips() === [] ? $this->style()->tooltip : array_find($this->tooltips(), $in)?->text;

        if ($tooltip !== $this->shownTooltip) {
            $this->shownTooltip = $tooltip;
            $this->widget->setTooltipText($tooltip);
        }
    }

    /** GTK's keycode is the platform's: macOS's own, and on Linux the kernel's and 8. */
    private function keyOf(int $keycode): ?Key
    {
        return PHP_OS_FAMILY === 'Darwin' ? Key::fromDarwin($keycode) : Key::fromLinux($keycode - 8);
    }

    private function modifiersOf(GtkEventController $controller): Modifiers
    {
        return $this->modifiers($controller->getCurrentEvent()?->getModifierState() ?? 0);
    }

    private function modifiers(int $state): Modifiers
    {
        return new Modifiers(
            ($state & GDK_SHIFT_MASK) !== 0,
            ($state & GDK_CONTROL_MASK) !== 0,
            ($state & GDK_ALT_MASK) !== 0,
            ($state & (GDK_META_MASK | GDK_SUPER_MASK)) !== 0,
        );
    }

    /**
     * @param list<GtkEventController> $controllers
     */
    private function addControllers(array $controllers): void
    {
        foreach ($controllers as $controller) {
            $this->widget->addController($controller);
        }
    }

    /**
     * @param list<GtkEventController> $controllers
     */
    private function dropControllers(array &$controllers): void
    {
        foreach ($controllers as $controller) {
            $this->widget->removeController($controller);
        }

        $controllers = [];
    }

    /**
     * The controllers' handlers hold the canvas and the canvas holds the widget, so they are taken off.
     */
    private function hearNobody(): void
    {
        $this->dropControllers($this->pointerControllers);
        $this->dropControllers($this->keyControllers);
        FocusFollower::forget($this->widget);
        $this->composer?->setClientWidget(null);
        $this->composer = null;
    }
}
