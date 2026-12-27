<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKTabView;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;

class GTKTabView extends TKTabView
{
    use HoldsChildren;

    protected \GtkNotebook $widget;

    public function native(): \GtkNotebook { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkNotebook::new();
        g_signal_connect($this->widget, 'switch-page', function ($nb, $page, int $pageNum): void {
            $this->tabChanged($pageNum);
        });
    }

    protected function applySelected(int $index): void { $this->widget->setCurrentPage($index); }

    protected function applyTitles(array $titles): void
    {
        $i = 0;
        foreach ($this->children as $child) {
            $native = $this->widgetOf($child);
            if ($native instanceof \GtkWidget && isset($titles[$i])) {
                $this->widget->setTabLabelText($native, $titles[$i]);
            }
            $i++;
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $index = (int) array_search($child, array_values($this->children), true);
            $title = $this->titles[$index] ?? $child->name();
            $this->widget->insertPage($native, \GtkLabel::new($title), $index);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof \GtkWidget) {
            $page = $this->widget->pageNum($native);
            if ($page >= 0) {
                $this->widget->removePage($page);
            }
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $shown = $this->widget->getCurrentPage();
        $this->detachChildNative($child);
        $this->attachChildNative($child);
        $this->widget->setCurrentPage($shown);
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
