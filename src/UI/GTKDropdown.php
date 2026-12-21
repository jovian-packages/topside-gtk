<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKDropdown;

class GTKDropdown extends TKDropdown
{
    protected \GtkDropDown $widget;

    public function native(): \GtkDropDown { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkDropDown::newFromStrings($this->options);
        if ($this->selected >= 0) {
            $this->widget->setSelected($this->selected);
        }
        g_signal_connect($this->widget, 'notify::selected', function (): void {
            $this->changed($this->widget->getSelected());
        });
    }

    protected function applyOptions(array $options): void
    {
        $this->widget->setModel(\GtkStringList::new($options));
    }

    protected function applySelected(int $index): void
    {
        if ($index >= 0) {
            $this->widget->setSelected($index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
