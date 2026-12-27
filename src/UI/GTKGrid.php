<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKGrid;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;

class GTKGrid extends TKGrid
{
    use HoldsChildren;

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
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $index = (int) array_search($child, array_values($this->children), true);
            $col = $index % $this->columns;
            $row = intdiv($index, $this->columns);
            $this->widget->attach($native, $col, $row, 1, 1);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $this->widget->remove($native);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        // Every child between the two places moves over by a cell.
        foreach ($this->children as $moved) {
            $this->detachChildNative($moved);
        }
        foreach ($this->children as $moved) {
            $this->attachChildNative($moved);
        }
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
