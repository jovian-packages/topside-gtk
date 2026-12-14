<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKTabView;
use Surface\Toolkits\UI\TKPrimitive;

class GTKTabView extends TKTabView
{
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
            $native = $child->native();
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
        $native = $child->native();
        if ($native instanceof \GtkWidget) {
            $index = count($this->children) - 1;
            $title = $this->titles[$index] ?? $child->name();
            $this->widget->appendPage($native, \GtkLabel::new($title));
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof \GtkWidget) {
            $page = $this->widget->pageNum($native);
            if ($page >= 0) {
                $this->widget->removePage($page);
            }
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->detachChildNative($child);
        $this->attachChildNative($child);
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
