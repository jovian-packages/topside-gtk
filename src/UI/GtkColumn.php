<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkWidget;
use GtkOrientation;
use Surface\Toolkits\UI\TKColumn;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;

class GTKColumn extends TKColumn
{
    protected GtkBox $widget;

    public function native(): GtkBox
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = GtkBox::new(GtkOrientation::VERTICAL, $this->spacing);
        $this->applyPadding($this->padding);
    }

    protected function applySpacing(int $spacing): void
    {
        $this->widget->setSpacing($spacing);
    }

    protected function applyPadding(Insets $padding): void
    {
        $this->widget->setMarginTop($padding->top);
        $this->widget->setMarginEnd($padding->right);
        $this->widget->setMarginBottom($padding->bottom);
        $this->widget->setMarginStart($padding->left);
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
        $native = $child->native();
        if ($native instanceof GtkWidget) {
            $this->widget->append($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof GtkWidget) {
            $this->widget->remove($native);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $ordered = array_values($this->children);
        $native = $child->native();
        if (!$native instanceof GtkWidget) {
            return;
        }

        $previous = $index > 0 ? $ordered[$index - 1]->native() : null;
        $this->widget->reorderChildAfter($native, $previous instanceof GtkWidget ? $previous : null);
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }
}
