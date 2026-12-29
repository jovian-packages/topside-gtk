<?php

namespace Jovian\UIToolkits\GTK\Menus;

use Closure;
use GMenu;
use GdkRectangle;
use GtkAlign;
use GtkDirectionType;
use GtkPopoverMenu;
use GtkWidget;
use GtkWindow;
use Jovian\UIToolkits\GTK\Menus\Concerns\BuildsMenus;
use Surface\Toolkits\Menus\Menu;

/**
 * One menu that pops up at a point of a widget, from when it is asked for until it has closed.
 */
class GTKContextMenu
{
    use BuildsMenus;

    protected GtkPopoverMenu $popover;

    /** The window whose focus is watched while the menu is open, and what watches it. */
    protected ?GtkWindow $window = null;

    protected int $keeping = 0;

    /** What hears the menu close. */
    protected int $closing;

    /** What had the keyboard as the menu opened, which an editing item is for. */
    protected ?GtkWidget $focused = null;

    /** @var array{0: string, 1: ?string}|null the item chosen, with the option of a choice */
    protected ?array $chosen = null;

    protected bool $ended = false;

    /**
     * @param float $x points from the widget's upper-left corner, as is $y
     * @param Closure(?string, ?string): void $answered
     */
    public function __construct(
        Menu $menu,
        protected GtkWidget $widget,
        float $x,
        float $y,
        protected Closure $answered,
    ) {
        $model = GMenu::new();
        $this->populateMenu($model, $menu->items, $menu->enabled, PHP_OS_FAMILY === 'Darwin', function (string $id, ?string $option): void {
            $this->chosen = [$id, $option];
        });

        $this->focused = $widget->getRoot()?->getFocus();
        $this->popover = GtkPopoverMenu::newFromModel($model);
        $this->popover->insertActionGroup($this->prefix(), $this->actionGroup());
        $this->popover->setHasArrow(false);
        $this->popover->setHalign(GtkAlign::START);
        $this->popover->setParent($widget);
        $this->popover->setPointingTo(new GdkRectangle((int) round($x), (int) round($y), 1, 1));

        // GTK closes the menu and then runs the item's action, so the answer waits for both.
        $this->closing = g_signal_connect($this->popover, 'closed', function (): void {
            g_idle_add(function (): bool {
                $this->end();

                return G_SOURCE_REMOVE;
            });
        });
    }

    public function popover(): GtkPopoverMenu
    {
        return $this->popover;
    }

    public function open(): void
    {
        $this->popover->popup();
        $window = $this->widget->getRoot();

        // On X11 a menu that opens with its corner under the pointer loses the focus to the window's first widget
        // as it does (GTK 4.14.5; one opened elsewhere keeps it), and the arrows move about behind the menu.
        if ($window instanceof GtkWindow) {
            $this->window = $window;
            $this->keeping = g_signal_connect($window, 'notify::focus-widget', function (): void {
                if (!$this->hasFocus()) {
                    g_idle_add(function (): bool {
                        if ($this->isShown() && !$this->hasFocus()) {
                            $this->popover->childFocus(GtkDirectionType::TAB_FORWARD);
                        }

                        return G_SOURCE_REMOVE;
                    });
                }
            });
        }
    }

    private function isShown(): bool
    {
        return !$this->ended && $this->popover->getMapped();
    }

    private function hasFocus(): bool
    {
        for ($widget = $this->window?->getFocus(); !is_null($widget); $widget = $widget->getParent()) {
            if ($widget === $this->popover) {
                return true;
            }
        }

        return false;
    }

    /**
     * Closes the menu, with nothing chosen.
     */
    public function cancel(): void
    {
        $this->chosen = null;
        $this->end();
    }

    protected function prefix(): string
    {
        return 'context';
    }

    protected function focusedWidget(): ?GtkWidget
    {
        return $this->focused;
    }

    private function end(): void
    {
        if ($this->ended) {
            return;
        }

        $this->ended = true;

        if (!is_null($this->window)) {
            g_signal_handler_disconnect($this->window, $this->keeping);
        }

        $this->popover->popdown();
        // A widget still holding a popover as it is let go of is a mistake to GTK.
        $this->popover->unparent();
        // The menu's own handlers hold it, and it holds what they are on.
        g_signal_handler_disconnect($this->popover, $this->closing);
        [$this->actions, $this->handlers] = [[], []];
        $this->focused?->grabFocus();
        ($this->answered)(...($this->chosen ?? [null, null]));
    }
}
