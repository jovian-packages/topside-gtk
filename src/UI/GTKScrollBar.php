<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkAdjustment;
use GtkOrientation;
use Surface\Toolkits\UI\TKScrollBar;

/**
 * A GtkScrollbar on its own, with no scrolled window to manage it. Its adjustment runs from nothing to the
 * content's whole length, of which a page is seen.
 */
class GTKScrollBar extends TKScrollBar
{
    protected \GtkScrollbar $widget;

    protected GtkAdjustment $adjustment;

    public function native(): \GtkScrollbar
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->adjustment = GtkAdjustment::new(0.0, 0.0, 0.0, 0.0, 0.0, 0.0);
        $this->widget = \GtkScrollbar::new($this->horizontal ? GtkOrientation::HORIZONTAL : GtkOrientation::VERTICAL, $this->adjustment);
        $this->applyRange($this->maximum, $this->page);

        g_signal_connect($this->adjustment, 'value-changed', function (): void {
            $this->moved($this->adjustment->getValue());
        });
    }

    protected function applyValue(float $value): void
    {
        $this->adjustment->setValue($value);
    }

    protected function applyRange(float $maximum, float $page): void
    {
        $this->adjustment->configure($this->value, 0.0, $maximum + $page, $page / 10.0, $page, $page);
        $this->applyEnabled($this->isEnabled());
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled && $this->scrolls());
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }
}
