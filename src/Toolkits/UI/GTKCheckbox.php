<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKCheckbox;

class GTKCheckbox extends TKCheckbox
{
    protected \GtkCheckButton $widget;

    public function native(): \GtkCheckButton { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkCheckButton::newWithLabel($this->label);
        $this->widget->setActive($this->checked);
        g_signal_connect($this->widget, 'toggled', function (): void {
            $this->toggled($this->widget->getActive());
        });
    }

    protected function applyLabel(string $label): void { $this->widget->setLabel($label); }
    protected function applyChecked(bool $checked): void { $this->widget->setActive($checked); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
