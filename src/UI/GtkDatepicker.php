<?php

namespace Jovian\UIToolkits\GTK\UI;

use DateTimeImmutable;
use GDateTime;
use GtkCalendar;
use Surface\Toolkits\UI\TKDatepicker;

class GTKDatepicker extends TKDatepicker
{
    protected GtkCalendar $widget;

    public function native(): GtkCalendar { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = GtkCalendar::new();
        g_signal_connect($this->widget, 'day-selected', function (): void {
            $dt = $this->widget->getDate();
            if (!is_null($dt)) {
                $this->changed(new DateTimeImmutable(sprintf('%04d-%02d-%02d', $dt->getYear(), $dt->getMonth(), $dt->getDayOfMonth())));
            }
        });
        $this->applyDate($this->date);
    }

    protected function applyDate(DateTimeImmutable $date): void
    {
        $dt = GDateTime::newLocal((int) $date->format('Y'), (int) $date->format('m'), (int) $date->format('d'), 0, 0, 0.0);
        if (!is_null($dt)) {
            $this->widget->selectDay($dt);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->setVisible(false); }
}
