<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKOverlay;
use Surface\Toolkits\UI\TKPrimitive;

class GTKOverlay extends TKOverlay
{
    protected \GtkOverlay $widget;

    public function native(): \GtkOverlay { return $this->widget; }

    protected function bootstrapNative(): void { $this->widget = \GtkOverlay::new(); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if (!$native instanceof \GtkWidget) { return; }

        if (is_null($this->widget->getChild())) {
            $this->widget->setChild($native);
        } else {
            $this->widget->addOverlay($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if (!$native instanceof \GtkWidget) { return; }

        if ($this->widget->getChild() === $native) {
            $this->widget->setChild(null);
        } else {
            $this->widget->removeOverlay($native);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->detachChildNative($child);
        $this->attachChildNative($child);
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
