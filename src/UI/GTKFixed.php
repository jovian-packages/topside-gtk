<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKFixed;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;
use Surface\Contracts\Toolkits\UI\TKPrimitive as PrimitiveContract;

class GTKFixed extends TKFixed
{
    use HoldsChildren;

    /** @var array<string, array{float, float}> where each child was placed, by its uuid */
    protected array $places = [];

    protected \GtkFixed $widget;

    public function native(): \GtkFixed { return $this->widget; }

    protected function bootstrapNative(): void { $this->widget = \GtkFixed::new(); }

    protected function applyChildFrame(PrimitiveContract $child, int $x, int $y, ?int $width, ?int $height): void
    {
        $native = $child->native();
        if ($native instanceof \GtkWidget) {
            $this->places[$child->uuid()] = [(float) $x, (float) $y];
            $this->widget->move($child instanceof TKPrimitive ? ($this->widgetOf($child) ?? $native) : $native, (float) $x, (float) $y);
            if (!is_null($width) || !is_null($height)) {
                $native->setSizeRequest($width ?? -1, $height ?? -1);
            }
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $this->widget->put($native, ...($this->places[$child->uuid()] ?? [0.0, 0.0]));
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $this->widget->remove($native);
        }
        if ($child->isRemoved()) {
            unset($this->places[$child->uuid()]);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->detachChildNative($child);
        $this->attachChildNative($child);
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
