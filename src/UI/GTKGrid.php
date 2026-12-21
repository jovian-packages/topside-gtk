<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKGrid;
use Surface\Toolkits\UI\TKPrimitive;

class GTKGrid extends TKGrid
{
    protected \GtkGrid $widget;

    public function native(): \GtkGrid { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkGrid::new();
        $this->applySpacing($this->spacing);
    }

    protected function applySpacing(int $spacing): void
    {
        $this->widget->setRowSpacing($spacing);
        $this->widget->setColumnSpacing($spacing);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof \GtkWidget) {
            $index = count($this->children) - 1;
            $col = $index % $this->columns;
            $row = intdiv($index, $this->columns);
            $this->widget->attach($native, $col, $row, 1, 1);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof \GtkWidget) {
            $this->widget->remove($native);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->detachChildNative($child);
        $this->attachChildNative($child);
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
