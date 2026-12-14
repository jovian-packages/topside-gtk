<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKProgressBar;

class GTKProgressBar extends TKProgressBar
{
    protected \GtkProgressBar $widget;

    public function native(): \GtkProgressBar { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkProgressBar::new();
        $this->applyFraction($this->fraction);
    }

    protected function applyFraction(?float $fraction): void
    {
        is_null($fraction) ? $this->widget->pulse() : $this->widget->setFraction($fraction);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
