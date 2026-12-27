<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkOrientation;
use Surface\Toolkits\UI\TKOverlay;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;

/**
 * A GtkOverlay takes its size from one main child and lays the rest over it. Topside's overlay has
 * no such child: its size is its style's, and no smaller than what lies in it. So the main child is
 * an empty box of the overlay's own and every Topside child lies over it in order from the lowest.
 * Each is counted in the overlay's size, unless the overlay's style holds it to a most size or a
 * shape: GTK has no most size, so what lies in such an overlay must not make it larger.
 */
class GTKOverlay extends TKOverlay
{
    use HoldsChildren;

    protected \GtkOverlay $widget;

    protected GtkBox $frame;

    /** Whether what lies in the overlay is counted in its size. */
    protected bool $measured = true;

    public function native(): \GtkOverlay { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkOverlay::new();
        $this->widget->setHexpand(false);
        $this->widget->setVexpand(false);
        $this->frame = GtkBox::new(GtkOrientation::HORIZONTAL, 0);
        $this->widget->setChild($this->frame);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $this->widget->addOverlay($native);
            $this->widget->setMeasureOverlay($native, $this->measured);
        }
    }

    /**
     * Counts what lies in the overlay in its size, or leaves its size to its style alone.
     */
    public function measureChildren(bool $measured): void
    {
        if ($this->measured !== $measured) {
            $this->measured = $measured;
            foreach ($this->children as $child) {
                $native = $this->widgetOf($child);
                if ($native instanceof \GtkWidget) {
                    $this->widget->setMeasureOverlay($native, $measured);
                }
            }
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $this->widget->removeOverlay($native);
        }
    }

    /**
     * GTK stacks overlays in the order they were added, so the moved child and every child above
     * its new place are taken off and laid back in order.
     */
    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        foreach (array_slice(array_values($this->children), $index) as $above) {
            $this->detachChildNative($above);
            $this->attachChildNative($above);
        }
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
