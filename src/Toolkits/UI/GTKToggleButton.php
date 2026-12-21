<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKToggleButton;

class GTKToggleButton extends TKToggleButton
{
    protected \GtkToggleButton $widget;

    public function native(): \GtkToggleButton { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkToggleButton::newWithLabel($this->label);
        $this->widget->setActive($this->pressed);
        g_signal_connect($this->widget, 'toggled', function (): void {
            $this->toggled($this->widget->getActive());
        });
    }

    protected function applyLabel(string $label): void { $this->widget->setLabel($label); }
    protected function applyPressed(bool $pressed): void { $this->widget->setActive($pressed); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
