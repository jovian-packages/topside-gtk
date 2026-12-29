<?php

namespace Jovian\UIToolkits\GTK\Menus;

use Closure;
use GtkCallbackAction;
use GtkPropagationPhase;
use GtkShortcut;
use GtkShortcutController;
use GtkShortcutTrigger;
use GtkWidget;
use Jovian\UIToolkits\GTK\Menus\Concerns\BuildsMenus;
use GMenu;
use GSimpleAction;
use GtkPopoverMenuBar;
use GtkWindow;
use GtkApplication;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowFrame;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowingAPI;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;

class GTKMenuBar implements NativeMenuBar
{
    use BuildsMenus;

    protected GMenu $model;

    protected ?GtkPopoverMenuBar $widget = null;

    /** The bar is in its window. */
    protected bool $isShown = false;

    /** @var list<mixed>|null what the items in the model are; null before there are any */
    protected ?array $shape = null;

    /** Hears the keys of the items' shortcuts. */
    protected ?GtkShortcutController $keys = null;

    /** @var array<string, Closure> what GTK's own About, Settings and Quit run, by action name */
    protected array $applicationHandlers = [];

    /** @var array<string, GSimpleAction> */
    protected array $applicationActions = [];

    protected bool $released = false;

    public function __construct(
        protected ?GtkWindow $window = null,
        protected ?bool $mac = null,
    ) {
        $this->mac ??= PHP_OS_FAMILY === 'Darwin';
        $this->model = GMenu::new();

        // On macOS the system shows the bar, from the model given to the application. Elsewhere
        // the bar is a widget at the top of its window.
        if (!$this->mac && !is_null($this->window)) {
            $this->widget = GtkPopoverMenuBar::newFromModel($this->model);
        }
    }

    public function model(): GMenu
    {
        return $this->model;
    }

    public function widget(): ?GtkPopoverMenuBar
    {
        return $this->widget;
    }

    public function sync(MenuDefinition $bar, bool $mac, Closure $onActivate): void
    {
        if ($this->released) {
            return;
        }

        $this->handlers = [];
        $this->shortcuts = [];
        $this->applicationHandlers = [];
        /** @var list<array{string, GMenu}> $built */
        $built = [];

        $application = null;
        $first = null;

        foreach ($bar->menus() as $menu) {
            if (!$menu instanceof Menu || !$menu->shownOn($mac)) {
                continue;
            }

            // On macOS GTK makes the application's menu itself, named for the process or its
            // bundle, with About, Settings, Hide and Quit in it: ours is not added beside it.
            if ($this->mac && $menu->application && is_null($application)) {
                $application = $menu;

                continue;
            }

            $submenu = GMenu::new();
            $this->populateMenu($submenu, $menu->items, $menu->enabled, $mac, $onActivate);
            $built[] = [$menu->title, $submenu];
            $first ??= $submenu;
        }

        if (!is_null($application)) {
            $kept = $this->handToApplicationMenu($application, $onActivate);

            if ($kept !== []) {
                // GTK's menu takes no item of ours: what it has no place for goes in the first
                // menu, or in a menu of the application's own when the bar has no other.
                if (is_null($first)) {
                    $first = GMenu::new();
                    $built[] = [$application->title, $first];
                }

                $this->populateMenu($first, $kept, $application->enabled, $mac, $onActivate);
            }
        }

        // Putting the items in again closes a menu that is open, so it is done only when they are others. What is
        // enabled or on is said by their actions, which are the ones the open menu has.
        $shape = $this->shapeOf($bar->menus(), $mac);

        if ($shape !== $this->shape) {
            $this->shape = $shape;
            $this->actions = array_intersect_key($this->actions, $this->handlers);
            $this->fill($built);
            $this->bindActions();
        }
    }

    /**
     * Shows these menus in place of the ones before.
     *
     * A bar in a window is replaced whole. GTK's keeps the item the pointer was last on after that item has been
     * taken from its model, and looks at it when the pointer comes back, which ends the program (GTK 4.14.5).
     *
     * @param list<array{string, GMenu}> $menus
     */
    private function fill(array $menus): void
    {
        $before = $this->widget;

        if (is_null($before)) {
            $this->model->removeAll();
        } else {
            $this->model = GMenu::new();
        }

        foreach ($menus as [$title, $submenu]) {
            $this->model->appendSubmenu($title, $submenu);
        }

        if (!is_null($before)) {
            $this->widget = GtkPopoverMenuBar::newFromModel($this->model);

            if ($this->isShown) {
                $this->show();
            }
        }
    }

    /**
     * Takes the application menu's About, Settings and Quit as the handlers of the items GTK's
     * own application menu has for them (its actions app.about, app.preferences and app.quit).
     *
     * @return list<MenuNode> the items GTK's menu has no place for
     */
    protected function handToApplicationMenu(Menu $menu, Closure $onActivate): array
    {
        $kept = [];

        foreach ($menu->items as $node) {
            if ($node instanceof Separator || !$node->shownOn(true)) {
                continue;
            }

            $kind = match (true) {
                $node instanceof About => StandardKind::ABOUT,
                $node instanceof StandardItem => $node->standard,
                default => null,
            };

            $action = match ($kind) {
                StandardKind::ABOUT => 'about',
                StandardKind::PREFERENCES => 'preferences',
                StandardKind::QUIT => 'quit',
                default => null,
            };

            if (!is_null($action)) {
                if ($menu->enabled && $node->enabled) {
                    $this->applicationHandlers[$action] = static fn() => $onActivate($node->id, null);
                }
            } elseif (!in_array($kind, [StandardKind::HIDE, StandardKind::HIDE_OTHERS, StandardKind::SHOW_ALL], true)) {
                // Hide, Hide Others and Show All are already in the menu GTK makes.
                $kept[] = $node;
            }
        }

        return $kept;
    }

    /**
     * Gives the application the actions its own menu's About, Settings and Quit run, and takes
     * away those this bar has no item for, which hides or disables them.
     */
    protected function bindApplicationActions(GtkApplication $application): void
    {
        $this->applicationActions = [];

        foreach (['about', 'preferences', 'quit'] as $name) {
            $handler = $this->applicationHandlers[$name] ?? null;

            if (is_null($handler)) {
                $application->removeAction($name);

                continue;
            }

            $action = GSimpleAction::new($name, null);
            g_signal_connect($action, 'activate', static function () use ($handler): void {
                $handler();
            });

            $application->addAction($action);
            $this->applicationActions[$name] = $action;
        }
    }

    public function show(): void
    {
        if ($this->released) {
            return;
        }

        if ($this->mac) {
            // A bar with no window is the one shown while no window has the focus.
            $application = $this->window?->getApplication() ?? GTKWindowingAPI::application();

            if ($application instanceof GtkApplication) {
                $application->setMenubar($this->model);
                $this->bindApplicationActions($application);
            }
        } elseif (!is_null($this->window) && !is_null($this->widget)) {
            GTKWindowFrame::of($this->window)->showMenuBar($this->widget);
            $this->isShown = true;
        }
    }

    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;

        if (!is_null($this->window) && !is_null($this->widget)) {
            GTKWindowFrame::of($this->window)->removeMenuBar($this->widget);
        }

        $this->unbindKeys();
        $this->widget = null;
        $this->model->removeAll();
        [$this->actions, $this->handlers, $this->shortcuts, $this->shape] = [[], [], [], null];
    }

    public function supports(StandardKind $kind): bool
    {
        return !$kind->isMacOnly() || $this->mac;
    }

    protected function prefix(): string
    {
        return 'win';
    }

    protected function focusedWidget(): ?GtkWidget
    {
        return $this->window?->getFocus();
    }

    /**
     * Gives the window the items' actions, and the keys that run them. The keys are the window's before they
     * are a widget's, as a menu's are, but for one that means something in a text field while the person is
     * in one.
     */
    protected function bindActions(): void
    {
        if (is_null($this->window)) {
            return;
        }

        $this->window->insertActionGroup($this->prefix(), $this->actionGroup());
        $this->unbindKeys();

        $this->keys = GtkShortcutController::new();
        $this->keys->setPropagationPhase(GtkPropagationPhase::CAPTURE);

        foreach ($this->shortcuts as $name => $shortcut) {
            $this->keys->addShortcut(GtkShortcut::new(
                GtkShortcutTrigger::parseString(Accelerator::of($shortcut)),
                GtkCallbackAction::new(function () use ($name, $shortcut): bool {
                    $action = $this->actions[$name] ?? null;

                    if (is_null($action) || !$action->getEnabled() || (Accelerator::isPlain($shortcut) && $this->isTyping())) {
                        return false;
                    }

                    $action->activate(null);

                    return true;
                }),
            ));
        }

        $this->window->addController($this->keys);
    }

    protected function unbindKeys(): void
    {
        if (!is_null($this->keys)) {
            $this->window?->removeController($this->keys);
            $this->keys = null;
        }
    }

    private function isTyping(): bool
    {
        $focused = $this->focusedWidget();

        return !is_null($focused) && in_array($focused->typeName(), ['GtkText', 'GtkTextView'], true);
    }
}
