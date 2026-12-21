<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKCollectionView;
use Surface\Contracts\Toolkits\UI\CollectionItem;

class GTKCollectionView extends TKCollectionView
{
    protected \GtkFlowBox $widget;

    /** @var array<string, \GtkButton> */
    protected array $buttons = [];

    public function native(): \GtkFlowBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkFlowBox::new();
        $this->applyItems($this->items);
    }

    protected function applyItems(array $items): void
    {
        foreach ($this->buttons as $btn) {
            $this->widget->remove($btn);
        }
        $this->buttons = [];

        foreach ($items as $item) {
            if (!$item instanceof CollectionItem) { continue; }
            $id = $item->id;
            $btn = \GtkButton::newWithLabel($item->title);
            g_signal_connect($btn, 'clicked', function () use ($id): void { $this->activated($id); });
            $this->buttons[$id] = $btn;
            $this->widget->append($btn);
        }
    }

    protected function applySelected(?string $id): void
    {
        foreach ($this->buttons as $itemId => $btn) {
            $itemId === $id ? $btn->addCssClass('suggested-action') : $btn->removeCssClass('suggested-action');
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
