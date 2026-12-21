<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKSpinner;

class GTKSpinner extends TKSpinner
{
    protected \GtkSpinner $widget;

    public function native(): \GtkSpinner { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkSpinner::new();
        $this->applySpinning($this->spinning);
    }

    protected function applySpinning(bool $spinning): void { $this->widget->setSpinning($spinning); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
