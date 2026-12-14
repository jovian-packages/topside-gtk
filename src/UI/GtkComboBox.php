<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkEntry;
use GtkLabel;
use GtkListView;
use GtkOrientation;
use GtkPopover;
use GtkSignalListItemFactory;
use GtkSingleSelection;
use GtkStringList;
use Surface\Toolkits\UI\TKComboBox;

class GTKComboBox extends TKComboBox
{
    protected GtkBox $box;

    protected GtkEntry $entry;

    protected GtkPopover $popover;

    protected GtkStringList $model;

    protected GtkSingleSelection $selection;

    public function native(): GtkBox { return $this->box; }

    public function entry(): GtkEntry { return $this->entry; }

    protected function bootstrapNative(): void
    {
        $this->box = GtkBox::new(GtkOrientation::HORIZONTAL, 0);
        $this->entry = GtkEntry::new();
        $this->entry->setHexpand(true);
        $this->box->append($this->entry);

        $this->model = GtkStringList::new($this->options);
        $this->selection = GtkSingleSelection::new($this->model);
        $factory = GtkSignalListItemFactory::new();
        g_signal_connect($factory, 'setup', static function ($f, $item): void {
            $item->setChild(GtkLabel::new(''));
        });
        g_signal_connect($factory, 'bind', function ($f, $item): void {
            $pos = $item->getPosition();
            $child = $item->getChild();
            if ($child instanceof GtkLabel && isset($this->options[$pos])) {
                $child->setText($this->options[$pos]);
            }
        });

        $listView = GtkListView::new($this->selection, $factory);
        g_signal_connect($listView, 'activate', function ($lv, int $pos): void {
            if (isset($this->options[$pos])) {
                $this->entry->getBuffer()->setText($this->options[$pos], strlen($this->options[$pos]));
                $this->popover->popdown();
                $this->changed($this->options[$pos]);
            }
        });

        $this->popover = GtkPopover::new();
        $this->popover->setChild($listView);
        $this->popover->setParent($this->entry);

        g_signal_connect($this->entry, 'changed', function (): void {
            $this->changed($this->entry->getBuffer()->getText());
        });

        $this->applyValue($this->value);
    }

    protected function applyValue(string $value): void
    {
        $this->entry->getBuffer()->setText($value, strlen($value));
    }

    protected function applyOptions(array $options): void
    {
        $this->model->splice(0, $this->model->getNItems(), $options);
    }

    protected function applyVisible(bool $visible): void { $this->box->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->entry->setSensitive($enabled); }
    protected function destroyNative(): void
    {
        $this->popover->unparent();
        $this->box->setVisible(false);
    }
}
