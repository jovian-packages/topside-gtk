<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKSlider;

class GTKSlider extends TKSlider
{
    protected \GtkScale $widget;

    public function native(): \GtkScale { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkScale::newWithRange(\GtkOrientation::HORIZONTAL, $this->min, $this->max, 1.0);
        $this->widget->setValue($this->value);
        // A GtkScale asks for no more room than its knob; until a style gives it a width it is as long as other toolkits' sliders.
        $this->widget->setSizeRequest(120, -1);
        g_signal_connect($this->widget, 'value-changed', function (): void {
            $this->changed($this->widget->getValue());
        });
    }

    protected function applyValue(float $value): void { $this->widget->setValue($value); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
