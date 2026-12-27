<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKSplitView;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;

class GTKSplitView extends TKSplitView
{
    use HoldsChildren;

    protected \GtkPaned $widget;

    public function native(): \GtkPaned { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkPaned::new($this->horizontal ? \GtkOrientation::HORIZONTAL : \GtkOrientation::VERTICAL);
        g_signal_connect($this->widget, 'notify::position', function (): void {
            $pos = $this->widget->getPosition();
            $this->moved(max(0.0, min(1.0, $pos / 400.0)));
        });
    }

    protected function applyPosition(float $fraction): void
    {
        $this->widget->setPosition((int) round($fraction * 400));
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if (!$native instanceof \GtkWidget) { return; }

        if (is_null($this->widget->getStartChild())) {
            $this->widget->setStartChild($native);
        } else {
            $this->widget->setEndChild($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($this->widget->getStartChild() === $native) {
            $this->widget->setStartChild(null);
        } elseif ($this->widget->getEndChild() === $native) {
            $this->widget->setEndChild(null);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->detachChildNative($child);
        $this->attachChildNative($child);
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
