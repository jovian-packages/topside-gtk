<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkColumnView;
use GtkColumnViewColumn;
use GtkLabel;
use GtkSignalListItemFactory;
use GtkSingleSelection;
use GtkStringList;
use Surface\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TableColumn;

class GTKTable extends TKTable
{
    protected GtkColumnView $widget;

    protected GtkStringList $model;

    protected GtkSingleSelection $selection;

    /** @var list<GtkColumnViewColumn> */
    protected array $nativeColumns = [];

    public function native(): GtkColumnView { return $this->widget; }

    public function selectionModel(): GtkSingleSelection { return $this->selection; }

    protected function bootstrapNative(): void
    {
        $this->model = GtkStringList::new([]);
        $this->selection = GtkSingleSelection::new($this->model);
        $this->widget = GtkColumnView::new($this->selection);

        g_signal_connect($this->selection, 'notify::selected', function (): void {
            $idx = $this->selection->getSelected();
            if ($idx >= 0 && $idx < count($this->rows)) {
                $this->rowSelected($idx);
            }
        });

        $this->applyColumns($this->columns);
        $this->applyRows($this->rows);
    }

    protected function applyColumns(array $columns): void
    {
        foreach ($this->nativeColumns as $col) {
            $this->widget->removeColumn($col);
        }
        $this->nativeColumns = [];

        foreach ($columns as $col) {
            if (!$col instanceof TableColumn) {
                continue;
            }
            $colId = $col->id;
            $factory = GtkSignalListItemFactory::new();
            g_signal_connect($factory, 'setup', static function ($f, $item): void {
                $item->setChild(GtkLabel::new(''));
            });
            g_signal_connect($factory, 'bind', function ($f, $item) use ($colId): void {
                $pos = $item->getPosition();
                $child = $item->getChild();
                if ($child instanceof GtkLabel) {
                    $child->setText((string) ($this->rows[$pos][$colId] ?? ''));
                }
            });
            $nativeCol = GtkColumnViewColumn::new($col->title, $factory);
            if (!is_null($col->width)) {
                $nativeCol->setFixedWidth($col->width);
            }
            $this->widget->appendColumn($nativeCol);
            $this->nativeColumns[] = $nativeCol;
        }
    }

    protected function applyRows(array $rows): void
    {
        $labels = [];
        foreach ($rows as $i => $row) {
            $labels[] = (string) $i;
        }
        $this->model->splice(0, $this->model->getNItems(), $labels);
    }

    protected function applySelectedRow(?int $index): void
    {
        if (!is_null($index) && $index >= 0 && $index < count($this->rows)) {
            $this->selection->setSelected($index);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->setVisible(false); }
}
