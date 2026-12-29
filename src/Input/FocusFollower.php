<?php

namespace Jovian\UIToolkits\GTK\Input;

use Closure;
use GtkPopoverMenu;
use GtkPopoverMenuBar;
use GtkWidget;
use GtkWindow;
use WeakMap;
use WeakReference;

/**
 * Tells widgets of the keyboard focus of the window they are in, as a person thinks of it: a menu that is open
 * has the keys, and what had the focus before it still has the focus. GTK moves the focus into a menu, and leaves
 * it on the menu bar once the menu has closed, from where it is brought back here.
 */
final class FocusFollower
{
    /** @var WeakMap<GtkWindow, self>|null */
    private static ?WeakMap $followers = null;

    /** @var WeakMap<GtkWidget, Closure(bool): void>|null what each widget that is followed is told through */
    private static ?WeakMap $told = null;

    /** The widget followed that has the focus, or has it but for a menu. */
    private ?WeakReference $holder = null;

    /** What had the focus last that is in no menu. */
    private ?WeakReference $last = null;

    private bool $wasInMenu = false;

    /**
     * Tells $changed each time a widget, or one inside it, takes or gives up the focus of its window. The one that
     * gives it up is told first.
     *
     * @param Closure(bool): void $changed
     */
    public static function follow(GtkWidget $widget, Closure $changed): void
    {
        self::$told ??= new WeakMap();
        $isNew = !isset(self::$told[$widget]);
        self::$told[$widget] = $changed;

        if ($isNew) {
            g_signal_connect($widget, 'notify::root', static function (GtkWidget $widget): void {
                self::watch($widget->getRoot());
            });
        }

        self::watch($widget->getRoot());
    }

    public static function forget(GtkWidget $widget): void
    {
        unset(self::$told[$widget]);
    }

    private static function watch(?object $window): void
    {
        self::$followers ??= new WeakMap();

        if ($window instanceof GtkWindow && !isset(self::$followers[$window])) {
            $follower = self::$followers[$window] = new self();
            g_signal_connect($window, 'notify::focus-widget', static fn (GtkWindow $window) => $follower->moved($window));
            $follower->moved($window);
        }
    }

    private function moved(GtkWindow $window): void
    {
        $focus = $window->getFocus();

        if (self::isIn($focus, GtkPopoverMenu::class)) {
            $this->wasInMenu = true;

            return;
        }

        if (self::isIn($focus, GtkPopoverMenuBar::class)) {
            if ($this->wasInMenu) {
                // Going from one menu to the next, the focus is on the bar in between.
                g_idle_add(function () use ($window): bool {
                    $focus = $window->getFocus();

                    if (self::isIn($focus, GtkPopoverMenuBar::class) && !self::isIn($focus, GtkPopoverMenu::class)) {
                        $this->last?->get()?->grabFocus();
                    }

                    return G_SOURCE_REMOVE;
                });
            }

            return;
        }

        $this->wasInMenu = false;
        $this->last = is_null($focus) ? null : WeakReference::create($focus);
        $holder = $focus;

        while (!is_null($holder) && !isset(self::$told[$holder])) {
            $holder = $holder->getParent();
        }

        $before = $this->holder?->get();

        if ($holder !== $before) {
            $this->holder = is_null($holder) ? null : WeakReference::create($holder);
            $this->tell($before, false);
            $this->tell($holder, true);
        }
    }

    private function tell(?GtkWidget $widget, bool $hasFocus): void
    {
        if (!is_null($widget) && isset(self::$told[$widget])) {
            (self::$told[$widget])($hasFocus);
        }
    }

    /**
     * @param class-string<GtkWidget> $kind
     */
    private static function isIn(?GtkWidget $widget, string $kind): bool
    {
        while (!is_null($widget) && !$widget instanceof $kind) {
            $widget = $widget->getParent();
        }

        return !is_null($widget);
    }
}
