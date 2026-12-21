<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKButton;

class GTKButton extends TKButton
{
    protected \GtkButton $widget;

    public function native(): \GtkButton
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkButton::newWithLabel($this->label);
        g_signal_connect($this->widget, 'clicked', function (): void {
            $this->clicked();
        });
    }

    protected function applyLabel(string $label): void
    {
        $this->widget->setLabel($label);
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
        $this->widget->hide();
    }
}
