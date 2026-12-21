<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKSeparator;

class GTKSeparator extends TKSeparator
{
    protected \GtkSeparator $widget;

    public function native(): \GtkSeparator { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkSeparator::new($this->horizontal ? \GtkOrientation::HORIZONTAL : \GtkOrientation::VERTICAL);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
