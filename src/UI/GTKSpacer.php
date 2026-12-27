<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkOrientation;
use Surface\Toolkits\UI\TKSpacer;

class GTKSpacer extends TKSpacer
{
    protected GtkBox $widget;

    public function native(): GtkBox
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = GtkBox::new(GtkOrientation::HORIZONTAL, 0);
        // Placed as it is attached: along a row it takes spare width, down a column spare height.
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function destroyNative(): void
    {
        $this->widget->setVisible(false);
    }
}
