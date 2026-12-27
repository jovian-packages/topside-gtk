<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkOrientation;
use Surface\Toolkits\UI\TKRow;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Justify;
use Jovian\UIToolkits\GTK\UI\Concerns\PacksChildren;

class GTKRow extends TKRow
{
    use PacksChildren;

    protected GtkBox $widget;

    public function native(): GtkBox
    {
        return $this->widget;
    }

    protected function box(): GtkBox
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = $this->makeBox(GtkOrientation::HORIZONTAL, $this->spacing);
        $this->packPadding($this->padding);
    }

    protected function applySpacing(int $spacing): void
    {
        $this->widget->setSpacing($spacing);
    }

    protected function applyPadding(Insets $padding): void
    {
        $this->packPadding($padding);
    }

    protected function applyJustify(Justify $justify): void
    {
        $this->packJustify($justify, false);
    }

    protected function applyHomogeneous(bool $homogeneous): void
    {
        $this->widget->setHomogeneous($homogeneous);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $this->packChild($child);
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $this->unpackChild($child);
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->repackChild($child, $index, array_values($this->children));
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }
}
