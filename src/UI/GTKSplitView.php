<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKSplitView;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;

class GTKSplitView extends TKSplitView
{
    use HoldsChildren;

    protected \GtkPaned $widget;

    /** How long the view was when the divider was last put in its place. */
    private int $laidOutFor = 0;

    public function native(): \GtkPaned { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkPaned::new($this->horizontal ? \GtkOrientation::HORIZONTAL : \GtkOrientation::VERTICAL);
        g_signal_connect($this->widget, 'notify::position', function (): void {
            // GTK moves the divider by itself as the view gets another size, which no person did.
            if ($this->extent() === $this->laidOutFor && $this->laidOutFor > 0) {
                $this->moved($this->widget->getPosition() / $this->laidOutFor);
            }
        });
        // Told as the view is laid out, which is no time to lay it out again.
        g_signal_connect($this->widget, 'notify::max-position', function (): void {
            g_idle_add(function (): bool {
                if ($this->extent() !== $this->laidOutFor) {
                    $this->quietly(fn () => $this->applyPosition($this->position));
                }

                return G_SOURCE_REMOVE;
            });
        });
    }

    protected function applyPosition(float $fraction): void
    {
        $this->laidOutFor = $this->extent();

        // With no size yet there is nothing to take a part of: it is done once there is one.
        if ($this->laidOutFor > 0) {
            $this->widget->setPosition((int) round($fraction * $this->laidOutFor));
        }
    }

    /**
     * How long the view is the way it is split, in points.
     */
    private function extent(): int
    {
        return $this->horizontal ? $this->widget->getWidth() : $this->widget->getHeight();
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
