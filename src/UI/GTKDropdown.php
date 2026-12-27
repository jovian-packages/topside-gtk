<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Contracts\Toolkits\UI\OptionIcon;
use Surface\Toolkits\UI\TKDropdown;

class GTKDropdown extends TKDropdown
{
    protected \GtkDropDown $widget;

    /** @var array<int, \GtkWidget> the tick of each option its open list shows */
    private array $ticks = [];

    public function native(): \GtkDropDown { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkDropDown::newFromStrings($this->options);
        if ($this->selected >= 0) {
            $this->widget->setSelected($this->selected);
        }
        g_signal_connect($this->widget, 'notify::selected', function (): void {
            $this->moveTick();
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

    /**
     * An option is drawn by a list item factory: one for the closed dropdown, one for the rows of
     * its list. Without an icon among the options GTK's own factory draws both.
     */
    protected function applyIcons(array $icons, bool $iconOnly): void
    {
        $this->ticks = [];
        $shown = array_filter($icons, static fn (?OptionIcon $icon): bool => !is_null($icon)) !== [];

        $this->widget->setFactory($shown ? $this->optionFactory($icons, $iconOnly, false) : null);
        $this->widget->setListFactory($shown ? $this->optionFactory($icons, false, true) : null);
    }

    /**
     * @param list<OptionIcon|null> $icons
     * @param bool $ticked whether the chosen option carries a tick, as a row of GTK's own list does
     */
    private function optionFactory(array $icons, bool $iconOnly, bool $ticked): \GtkSignalListItemFactory
    {
        $factory = \GtkSignalListItemFactory::new();

        g_signal_connect($factory, 'setup', static function ($factory, \GtkListItem $item) use ($ticked): void {
            $row = \GtkBox::new(\GtkOrientation::HORIZONTAL, 6);
            $row->append(\GtkImage::newFromIconName(null));
            $row->append(\GtkLabel::new(''));
            if ($ticked) {
                $row->append(\GtkImage::newFromIconName('object-select-symbolic'));
            }
            $item->setChild($row);
        });

        g_signal_connect($factory, 'bind', function ($factory, \GtkListItem $item) use ($icons, $iconOnly, $ticked): void {
            $index = (int) $item->getPosition();
            $image = $item->getChild()?->getFirstChild();
            $label = $image?->getNextSibling();
            if (!$image instanceof \GtkImage || !$label instanceof \GtkLabel) {
                return;
            }

            $icon = $icons[$index] ?? null;
            if (!is_null($icon?->file) && is_file($icon->file)) {
                $image->setFromFile($icon->file);
            } else {
                $image->setFromIconName($icon?->symbol);
            }
            $image->setPixelSize(16);
            $image->setVisible(!is_null($icon));

            $label->setText($this->options[$index] ?? '');
            $label->setVisible(!$iconOnly || is_null($icon));

            $tick = $label->getNextSibling();
            if ($ticked && !is_null($tick)) {
                $this->ticks[$index] = $tick;
                $tick->setOpacity($index === (int) $this->widget->getSelected() ? 1.0 : 0.0);
            }
        });

        if ($ticked) {
            g_signal_connect($factory, 'unbind', function ($factory, \GtkListItem $item): void {
                unset($this->ticks[(int) $item->getPosition()]);
            });
        }

        return $factory;
    }

    private function moveTick(): void
    {
        $selected = (int) $this->widget->getSelected();
        foreach ($this->ticks as $index => $tick) {
            $tick->setOpacity($index === $selected ? 1.0 : 0.0);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
