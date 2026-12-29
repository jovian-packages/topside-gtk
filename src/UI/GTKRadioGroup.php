<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkCheckButton;
use GtkOrientation;
use Surface\Toolkits\UI\TKRadioGroup;

/**
 * Check buttons in a box of their own, each in the first one's group: GTK draws grouped check buttons as
 * radio buttons and keeps one of them on.
 */
class GTKRadioGroup extends TKRadioGroup
{
    protected GtkBox $widget;

    /** @var list<GtkCheckButton> */
    protected array $buttons = [];

    public function native(): GtkBox
    {
        return $this->widget;
    }

    /**
     * @return list<GtkCheckButton> each option's button, in order
     */
    public function buttons(): array
    {
        return $this->buttons;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = GtkBox::new($this->horizontal ? GtkOrientation::HORIZONTAL : GtkOrientation::VERTICAL, $this->horizontal ? 16 : 6);
        $this->applyOptions($this->options);
        $this->applySelected($this->selected);
    }

    protected function applyOptions(array $options): void
    {
        foreach ($this->buttons as $button) {
            $this->widget->remove($button);
        }

        $this->buttons = [];

        foreach ($options as $index => $label) {
            $button = GtkCheckButton::newWithLabel($label);

            if ($this->buttons !== []) {
                g_object_set_property($button, 'group', $this->buttons[0]);
            }

            g_signal_connect($button, 'toggled', function (GtkCheckButton $button) use ($index): void {
                // The button that went off says so too.
                if ($button->getActive()) {
                    $this->chosen($index);
                }
            });
            $this->widget->append($button);
            $this->buttons[] = $button;
        }
    }

    protected function applySelected(int $index): void
    {
        foreach ($this->buttons as $at => $button) {
            $button->setActive($at === $index);
        }
    }

    protected function applyDisabledOptions(array $indexes): void
    {
        foreach ($this->buttons as $at => $button) {
            $button->setSensitive(!in_array($at, $indexes, true));
        }
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }
}
