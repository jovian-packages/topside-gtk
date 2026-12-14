<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKToggle;

class GTKToggle extends TKToggle
{
    protected \GtkSwitch $widget;

    public function native(): \GtkSwitch { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkSwitch::new();
        $this->widget->setActive($this->on);
        g_signal_connect($this->widget, 'state-set', function (mixed $_w, bool $state): bool {
            $this->toggled($state);

            return false;
        });
    }

    protected function applyOn(bool $on): void { $this->widget->setActive($on); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
