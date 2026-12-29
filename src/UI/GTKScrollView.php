<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkOrientation;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Toolkits\UI\TKScrollView;
use Jovian\UIToolkits\GTK\UI\Concerns\PacksChildren;

/**
 * A GtkScrolledWindow scrolls one child, so the scrolled content is a box of the view's own that
 * stacks every child, with the view's spacing between them.
 */
class GTKScrollView extends TKScrollView
{
    use PacksChildren;

    protected \GtkScrolledWindow $widget;

    protected GtkBox $content;

    public function native(): \GtkScrolledWindow { return $this->widget; }

    protected function box(): GtkBox { return $this->content; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkScrolledWindow::new();
        $this->widget->setHexpand(false);
        $this->widget->setVexpand(false);
        $this->widget->setPolicy(
            $this->horizontal ? \GtkPolicyType::AUTOMATIC : \GtkPolicyType::EXTERNAL,
            $this->vertical ? \GtkPolicyType::AUTOMATIC : \GtkPolicyType::EXTERNAL,
        );
        // On an axis that does not scroll there is no bar, and the content's size does not hold the
        // window open; the view still asks for as much room as its content has use for.
        g_object_set_property($this->widget, 'propagate-natural-width', !$this->horizontal);
        g_object_set_property($this->widget, 'propagate-natural-height', !$this->vertical);

        // Content that only scrolls sideways runs along; any other runs down.
        $this->content = $this->makeBox(
            $this->horizontal && !$this->vertical ? GtkOrientation::HORIZONTAL : GtkOrientation::VERTICAL,
            $this->spacing,
        );
        $this->widget->setChild($this->content);

        $vadj = $this->widget->getVadjustment();
        $hadj = $this->widget->getHadjustment();
        // What is seen changes as the view is laid out and resized too, which GTK tells as changed;
        // it tells the same when only the content grows, and that is not reported.
        $seen = null;
        $moved = function () use ($vadj, $hadj, &$seen): void {
            $now = [
                (int) round($hadj->getValue()),
                (int) round($vadj->getValue()),
                (int) round($hadj->getPageSize()),
                (int) round($vadj->getPageSize()),
            ];
            if ($now !== $seen) {
                $seen = $now;
                $this->scrolled(...$now);
            }
        };
        foreach ([$vadj, $hadj] as $adjustment) {
            g_signal_connect($adjustment, 'value-changed', $moved);
            g_signal_connect($adjustment, 'changed', $moved);
        }
    }

    protected function applySpacing(int $spacing): void { $this->content->setSpacing($spacing); }
    /**
     * An adjustment holds a value within the content it was last told of, so an offset past it stops short
     * until the content has been laid out.
     */
    protected function applyOffset(int $x, int $y): array
    {
        if ($this->horizontal) {
            $this->widget->getHadjustment()->setValue($x);
        }
        if ($this->vertical) {
            $this->widget->getVadjustment()->setValue($y);
        }

        return [(int) round($this->widget->getHadjustment()->getValue()), (int) round($this->widget->getVadjustment()->getValue())];
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function attachChildNative(TKPrimitive $child): void { $this->packChild($child); }
    protected function detachChildNative(TKPrimitive $child): void { $this->unpackChild($child); }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $this->repackChild($child, $index, array_values($this->children));
    }

    protected function destroyNative(): void { $this->widget->hide(); }
}
