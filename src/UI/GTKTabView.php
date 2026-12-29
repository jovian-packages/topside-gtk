<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkButton;
use GtkLabel;
use GtkNotebook;
use GtkOrientation;
use GtkWidget;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;
use Surface\Contracts\Toolkits\UI\Tab;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Toolkits\UI\TKTabView;
use WeakMap;

/**
 * A GtkNotebook. A tab the view manages is a label with a mark before it while the tab is changed, and a
 * close button after it while it can be closed.
 */
class GTKTabView extends TKTabView
{
    use HoldsChildren;

    protected GtkNotebook $widget;

    /** @var WeakMap<TKPrimitive, array{label: GtkLabel, close: GtkButton}> what is in the tab of each page, while the tabs are managed */
    protected WeakMap $parts;

    public function native(): GtkNotebook
    {
        return $this->widget;
    }

    /**
     * @return array{label: GtkLabel, close: GtkButton}|null
     */
    public function partsOf(TKPrimitive $page): ?array
    {
        return $this->parts[$page] ?? null;
    }

    protected function bootstrapNative(): void
    {
        $this->parts = new WeakMap();
        $this->widget = GtkNotebook::new();

        if ($this->managed) {
            // Many tabs scroll along the bar and do not hold the window open.
            $this->widget->setScrollable(true);
        }

        g_signal_connect($this->widget, 'switch-page', function ($notebook, $page, int $number): void {
            $this->tabChanged($number);
        });
        g_signal_connect($this->widget, 'page-reordered', function ($notebook, GtkWidget $widget, int $number): void {
            $page = array_find($this->children, fn (TKPrimitive $child): bool => $this->widgetOf($child) === $widget);

            if (!is_null($page)) {
                $this->tabDropped($page, $number);
            }
        });
    }

    protected function applySelected(int $index): void
    {
        $this->widget->setCurrentPage($index);
    }

    protected function applyTitles(array $titles): void
    {
        foreach (array_values($this->children) as $index => $child) {
            $widget = $this->widgetOf($child);

            if (!$this->managed && !is_null($widget) && isset($titles[$index])) {
                $this->widget->setTabLabelText($widget, $titles[$index]);
            }
        }
    }

    protected function applyTab(TKPrimitive $page, Tab $tab): bool
    {
        $parts = $this->partsOf($page);

        if (is_null($parts)) {
            return false;
        }

        $parts['label']->setText(($tab->changed ? '• ' : '').$tab->title);
        $parts['close']->setVisible($this->isClosable() && $tab->closable);

        return true;
    }

    protected function applyClosable(bool $closable): bool
    {
        foreach ($this->children as $page) {
            $this->applyTab($page, $this->tabOf($page));
        }

        return true;
    }

    protected function applyReorderable(bool $reorderable): bool
    {
        foreach ($this->children as $page) {
            $this->letReorder($page, $reorderable);
        }

        return true;
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $widget = $this->widgetOf($child);

        if (!is_null($widget)) {
            $index = (int) array_search($child, array_values($this->children), true);
            $this->widget->insertPage($widget, $this->managed ? $this->makeTab($child) : GtkLabel::new($this->titles[$index] ?? $child->name()), $index);
            $this->letReorder($child, $this->managed && $this->isReorderable());
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $widget = $this->widgetOf($child);
        $page = is_null($widget) ? -1 : $this->widget->pageNum($widget);

        if ($page >= 0) {
            $this->widget->removePage($page);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $widget = $this->widgetOf($child);

        // A page the person dragged is where it was let go already.
        if (is_null($widget) || $this->widget->pageNum($widget) === $index) {
            return;
        }

        $this->detachChildNative($child);
        $this->attachChildNative($child);

        if ($this->managed) {
            $this->applyTab($child, $this->tabOf($child));
        }
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }

    private function makeTab(TKPrimitive $page): GtkWidget
    {
        $label = GtkLabel::new($page->name());
        $close = GtkButton::new();
        $close->setChild(\GtkImage::newFromIconName('window-close-symbolic'));
        $close->addCssClass('flat');
        $close->addCssClass('circular');
        $close->setVisible(false);
        g_object_set_property($close, 'focus-on-click', false);
        g_signal_connect($close, 'clicked', function () use ($page): void {
            $this->closePressed($page);
        });

        $tab = GtkBox::new(GtkOrientation::HORIZONTAL, 6);
        $tab->append($label);
        $tab->append($close);
        $this->parts[$page] = ['label' => $label, 'close' => $close];

        return $tab;
    }

    private function letReorder(TKPrimitive $page, bool $reorderable): void
    {
        $widget = $this->widgetOf($page);

        if (!is_null($widget) && $this->widget->pageNum($widget) >= 0) {
            $this->widget->setTabReorderable($widget, $reorderable);
        }
    }
}
