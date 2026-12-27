<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKFlow;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;

class GTKFlow extends TKFlow
{
    use HoldsChildren;

    protected \GtkFlowBox $widget;

    public function native(): \GtkFlowBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkFlowBox::new();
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
            $this->widget->append($native);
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
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $this->widget->remove($native);
            $this->widget->insert($native, $index);
        }
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
