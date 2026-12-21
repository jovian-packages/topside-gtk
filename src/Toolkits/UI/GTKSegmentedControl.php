<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKSegmentedControl;

class GTKSegmentedControl extends TKSegmentedControl
{
    protected \GtkBox $widget;

    /** @var list<\GtkToggleButton> */
    protected array $buttons = [];

    public function native(): \GtkBox { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkBox::new(\GtkOrientation::HORIZONTAL, 0);
        $this->widget->addCssClass('linked');
        $this->applySegments($this->segments);
    }

    protected function applySegments(array $segments): void
    {
        foreach ($this->buttons as $btn) {
            $this->widget->remove($btn);
        }
        $this->buttons = [];

        $first = null;
        foreach ($segments as $index => $label) {
            $btn = \GtkToggleButton::newWithLabel($label);
            if (!is_null($first)) {
                $btn->setGroup($first);
            } else {
                $first = $btn;
            }
            $btn->setActive($index === $this->selected);
            g_signal_connect($btn, 'toggled', function () use ($btn, $index): void {
                if ($btn->getActive()) {
                    $this->changed($index);
                }
            });
            $this->buttons[] = $btn;
            $this->widget->append($btn);
        }
    }

    protected function applySelected(int $index): void
    {
        if (isset($this->buttons[$index])) {
            $this->buttons[$index]->setActive(true);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
