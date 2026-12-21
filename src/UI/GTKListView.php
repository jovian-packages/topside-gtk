<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkLabel;
use GtkListView as NativeListView;
use GtkSignalListItemFactory;
use GtkSingleSelection;
use GtkStringList;
use Surface\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\ListRow;

class GTKListView extends TKListView
{
    protected NativeListView $widget;

    protected GtkStringList $model;

    protected GtkSingleSelection $selection;

    public function native(): NativeListView { return $this->widget; }

    public function selectionModel(): GtkSingleSelection { return $this->selection; }

    protected function bootstrapNative(): void
    {
        $this->model = GtkStringList::new([]);
        $this->selection = GtkSingleSelection::new($this->model);

        $factory = GtkSignalListItemFactory::new();
        g_signal_connect($factory, 'setup', static function ($f, $item): void {
            $item->setChild(GtkLabel::new(''));
        });
        g_signal_connect($factory, 'bind', function ($f, $item): void {
            $pos = $item->getPosition();
            $child = $item->getChild();
            if ($child instanceof GtkLabel && isset($this->rows[$pos])) {
                $row = $this->rows[$pos];
                $child->setText(is_null($row->subtitle) ? $row->title : "{$row->title} — {$row->subtitle}");
            }
        });

        $this->widget = NativeListView::new($this->selection, $factory);
        g_signal_connect($this->widget, 'activate', function ($lv, int $pos): void {
            if (isset($this->rows[$pos])) {
                $this->activated($this->rows[$pos]->id);
            }
        });

        $this->applyRows($this->rows);
    }

    protected function applyRows(array $rows): void
    {
        $labels = [];
        foreach ($rows as $row) {
            if (!$row instanceof ListRow) {
                continue;
            }
            $labels[] = is_null($row->subtitle) ? $row->title : "{$row->title} — {$row->subtitle}";
        }
        $this->model->splice(0, $this->model->getNItems(), $labels);
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id)) {
            return;
        }
        foreach ($this->rows as $idx => $row) {
            if ($row->id === $id) {
                $this->selection->setSelected($idx);

                return;
            }
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->setVisible(false); }
}
