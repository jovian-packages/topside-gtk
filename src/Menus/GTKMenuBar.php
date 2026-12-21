<?php

namespace Jovian\UIToolkits\GTK\Menus;

use Closure;
use GMenu;
use GMenuItem;
use GSimpleAction;
use GtkPopoverMenuBar;
use GtkWindow;
use GtkApplication;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowFrame;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowingAPI;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\Menus\MenuDefinition;

class GTKMenuBar implements NativeMenuBar
{
    protected GMenu $model;

    protected ?GtkPopoverMenuBar $widget = null;

    /** @var array<string, GSimpleAction> */
    protected array $actions = [];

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

        $this->model->removeAll();
        $this->actions = [];
        $this->applicationHandlers = [];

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
            $this->model->appendSubmenu($menu->title, $submenu);
            $first ??= $submenu;
        }

        if (!is_null($application)) {
            $kept = $this->handToApplicationMenu($application, $onActivate);

            if ($kept !== []) {
                // GTK's menu takes no item of ours: what it has no place for goes in the first
                // menu, or in a menu of the application's own when the bar has no other.
                if (is_null($first)) {
                    $first = GMenu::new();
                    $this->model->appendSubmenu($application->title, $first);
                }

                $this->populateMenu($first, $kept, $application->enabled, $mac, $onActivate);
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

        $this->model->removeAll();
        $this->actions = [];
        $this->widget = null;
    }

    public function supports(StandardKind $kind): bool
    {
        return !$kind->isMacOnly() || $this->mac;
    }

    /**
     * @param list<MenuNode> $nodes
     */
    protected function populateMenu(
        GMenu $target,
        array $nodes,
        bool $ancestorsEnabled,
        bool $mac,
        Closure $onActivate,
    ): void {
        $section = GMenu::new();
        $hasSectionItems = false;

        foreach ($nodes as $node) {
            if (!$node->shownOn($mac)) {
                continue;
            }

            if ($node instanceof Separator) {
                if ($hasSectionItems) {
                    $target->appendSection(null, $section);
                    $section = GMenu::new();
                    $hasSectionItems = false;
                }

                continue;
            }

            if ($node instanceof Menu) {
                $submenu = GMenu::new();
                $this->populateMenu($submenu, $node->items, $ancestorsEnabled && $node->enabled, $mac, $onActivate);
                $section->appendSubmenu($node->title, $submenu);
                $hasSectionItems = true;

                continue;
            }

            if ($node instanceof Item || $node instanceof Toggle || $node instanceof StandardItem || $node instanceof About) {
                $actionName = $this->actionName($node->id);
                $detailed = "win.{$actionName}";
                $item = GMenuItem::new((string) $node->label, $detailed);
                $section->appendItem($item);
                $hasSectionItems = true;

                $this->registerAction($actionName, $ancestorsEnabled && $node->enabled, static fn() => $onActivate($node->id, null));

                continue;
            }

            if ($node instanceof Choice) {
                $enabled = $ancestorsEnabled && $node->enabled;
                foreach ($node->options as $optionValue => $optionLabel) {
                    $value = (string) $optionValue;
                    $actionName = $this->actionName("{$node->id}.{$value}");
                    $detailed = "win.{$actionName}";
                    $item = GMenuItem::new($optionLabel, $detailed);
                    $section->appendItem($item);
                    $hasSectionItems = true;

                    $this->registerAction($actionName, $enabled, static fn() => $onActivate($node->id, $value));
                }
            }
        }

        if ($hasSectionItems) {
            $target->appendSection(null, $section);
        }
    }

    protected function registerAction(string $name, bool $enabled, Closure $handler): void
    {
        $action = GSimpleAction::new($name, null);
        $action->setEnabled($enabled);
        g_signal_connect($action, 'activate', static function () use ($handler): void {
            $handler();
        });

        $this->actions[$name] = $action;

        if (!is_null($this->window)) {
            $group = \GSimpleActionGroup::new();
            foreach ($this->actions as $registered) {
                $group->addAction($registered);
            }
            $this->window->insertActionGroup('win', $group);
        }
    }

    protected function actionName(string $id): string
    {
        return 'm-'.preg_replace('/[^A-Za-z0-9.-]/', '-', $id);
    }
}
