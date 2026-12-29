<?php

namespace Jovian\UIToolkits\GTK\Menus\Concerns;

use Closure;
use GMenu;
use GMenuItem;
use GSimpleAction;
use GSimpleActionGroup;
use GVariant;
use GtkWidget;
use Jovian\UIToolkits\GTK\Menus\EditingAction;
use Jovian\UIToolkits\GTK\Menus\Accelerator;
use Surface\Contracts\Toolkits\Menus\MenuNode;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Choice;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Menus\Toggle;

/**
 * How a menu is made of GTK's menu model, whose items name actions, and the actions themselves. An item that
 * is on or off has an action with that for its state, which GTK shows as a checkmark.
 */
trait BuildsMenus
{
    /** @var array<string, GSimpleAction> each item's action, by its name */
    protected array $actions = [];

    /** @var array<string, Closure> what each action runs, by its name */
    protected array $handlers = [];

    /** @var array<string, Shortcut> the shortcut of each action that has one, by the action's name */
    protected array $shortcuts = [];

    /** The name the actions' group has on its widget. */
    abstract protected function prefix(): string;

    /** The widget that has the keyboard, which an editing item is for. */
    abstract protected function focusedWidget(): ?GtkWidget;

    /**
     * @param list<MenuNode> $nodes
     * @param Closure(string, ?string): void $onActivate given an item's id, and the option of a choice
     */
    protected function populateMenu(GMenu $target, array $nodes, bool $ancestorsEnabled, bool $mac, Closure $onActivate): void
    {
        $section = GMenu::new();

        foreach ($nodes as $node) {
            if (!$node->shownOn($mac)) {
                continue;
            }

            if ($node instanceof Separator) {
                if ($section->getNItems() > 0) {
                    $target->appendSection(null, $section);
                    $section = GMenu::new();
                }

                continue;
            }

            $enabled = $ancestorsEnabled && $node->enabled;

            if ($node instanceof Menu) {
                $submenu = GMenu::new();
                $this->populateMenu($submenu, $node->items, $enabled, $mac, $onActivate);
                $section->appendSubmenu($node->title, $submenu);
            } elseif ($node instanceof Choice) {
                foreach ($node->options as $value => $label) {
                    $value = (string) $value;
                    $this->appendItem($section, "{$node->id}.{$value}", $label, $enabled, null, static fn () => $onActivate($node->id, $value), $node->selected === $value);
                }
            } elseif ($node instanceof StandardItem && !is_null($editing = EditingAction::of($node))) {
                $this->appendItem($section, $node->id, $node->label, $enabled, $editing->shortcut, fn (): bool => $editing->runOn($this->focusedWidget()));
            } elseif ($node instanceof Toggle) {
                $this->appendItem($section, $node->id, $node->label, $enabled, $node->shortcut, static fn () => $onActivate($node->id, null), $node->checked);
            } elseif ($node instanceof Item || $node instanceof StandardItem) {
                $this->appendItem($section, $node->id, $node->label, $enabled, $node->shortcut, static fn () => $onActivate($node->id, null));
            } elseif ($node instanceof About) {
                $this->appendItem($section, $node->id, (string) $node->label, $enabled, null, static fn () => $onActivate($node->id, null));
            }
        }

        if ($section->getNItems() > 0) {
            $target->appendSection(null, $section);
        }
    }

    /**
     * @param bool|null $checked null for an item that is neither on nor off
     */
    private function appendItem(GMenu $section, string $id, string $label, bool $enabled, ?Shortcut $shortcut, Closure $handler, ?bool $checked = null): void
    {
        $name = $this->actionName($id);
        $this->handlers[$name] = $handler;
        $action = $this->actions[$name] ?? null;

        if (is_null($action) || is_null($action->getState()) !== is_null($checked)) {
            $action = is_null($checked) ? GSimpleAction::new($name, null) : GSimpleAction::newStateful($name, null, GVariant::newBoolean($checked));
            // With a handler of its own the action keeps its state, which is what is true and not what was chosen.
            g_signal_connect($action, 'activate', function () use ($name): void {
                ($this->handlers[$name] ?? static fn () => null)();
            });
            $this->actions[$name] = $action;
        } elseif (!is_null($checked)) {
            $action->setState(GVariant::newBoolean($checked));
        }

        $action->setEnabled($enabled);

        $item = GMenuItem::new($label, "{$this->prefix()}.{$name}");

        if (!is_null($shortcut)) {
            $this->shortcuts[$name] = $shortcut;
            $item->setAttributeValue('accel', GVariant::newString(Accelerator::of($shortcut)));
        }

        $section->appendItem($item);
    }

    /**
     * What a menu's items are, apart from whether they are enabled and on: two that are the same differ only in
     * their actions.
     *
     * @param list<MenuNode> $nodes
     * @return list<mixed>
     */
    protected function shapeOf(array $nodes, bool $mac): array
    {
        return array_values(array_map(fn (MenuNode $node): array => match (true) {
            $node instanceof Menu => [$node->title, $this->shapeOf($node->items, $mac)],
            $node instanceof Choice => [$node->id, $node->options],
            $node instanceof Separator => [],
            $node instanceof About => [$node->id, $node->label],
            default => [$node::class, $node->id, $node->label, $node->shortcut?->toSpec()],
        }, array_filter($nodes, static fn (MenuNode $node): bool => $node->shownOn($mac))));
    }

    protected function actionGroup(): GSimpleActionGroup
    {
        $group = GSimpleActionGroup::new();

        foreach ($this->actions as $action) {
            $group->addAction($action);
        }

        return $group;
    }

    protected function actionName(string $id): string
    {
        return 'm-'.preg_replace('/[^A-Za-z0-9.-]/', '-', $id);
    }
}
