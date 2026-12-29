<?php

namespace Jovian\UIToolkits\GTK\UI;

use GdkRectangle;
use GtkBox;
use GtkCustomLayout;
use GtkOrientation;
use GtkSizeRequestMode;
use GtkWidget;
use Jovian\UIToolkits\GTK\UI\Concerns\HoldsChildren;
use Surface\Toolkits\UI\TKFlow;
use Surface\Toolkits\UI\TKPrimitive;
use WeakReference;

/**
 * Children side by side at their own widths, on as many lines as they need, as words in a paragraph. GTK's
 * GtkFlowBox lines its children up in columns of one width, so a box with a layout of its own stands here.
 */
class GTKFlow extends TKFlow
{
    use HoldsChildren;

    protected GtkBox $widget;

    public function native(): GtkBox
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        // The widget holds the layout, so the layout does not hold the flow, which holds the widget.
        $flow = WeakReference::create($this);
        $this->widget = GtkBox::new(GtkOrientation::HORIZONTAL, 0);
        $this->widget->setLayoutManager(GtkCustomLayout::new(
            static fn (GtkBox $box): GtkSizeRequestMode => GtkSizeRequestMode::HEIGHT_FOR_WIDTH,
            static function (GtkBox $box, GtkOrientation $orientation, int $forSize, int &$minimum, int &$natural) use ($flow): void {
                $spacing = $flow->get()?->spacing() ?? 0;
                [$minimum, $natural] = $orientation === GtkOrientation::HORIZONTAL
                    ? self::width($box, $spacing)
                    : array_fill(0, 2, self::arrange($box, $spacing, $forSize)['height']);
            },
            static function (GtkBox $box, int $width, int $height) use ($flow): void {
                foreach (self::arrange($box, $flow->get()?->spacing() ?? 0, $width)['places'] as [$widget, $place]) {
                    $widget->sizeAllocate($place, -1);
                }
            },
        ));
    }

    protected function applySpacing(int $spacing): void
    {
        $this->widget->getLayoutManager()?->layoutChanged();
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
            $this->widget->append($widget);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        $widget = $this->widgetOf($child);

        if (!is_null($widget)) {
            $this->widget->remove($widget);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void
    {
        $widget = $this->widgetOf($child);

        if (!is_null($widget)) {
            $before = $index > 0 ? $this->widgetOf(array_values($this->children)[$index - 1]) : null;
            $this->widget->reorderChildAfter($widget, $before);
        }
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }

    /**
     * The least width, which is that of the widest child, and the width that holds them all on one line.
     *
     * @return array{int, int}
     */
    private static function width(GtkBox $box, int $spacing): array
    {
        $widths = array_map(static fn (GtkWidget $child): array => $child->measure(GtkOrientation::HORIZONTAL, -1), self::shown($box));

        return $widths === []
            ? [0, 0]
            : [max(array_column($widths, 'minimum')), array_sum(array_column($widths, 'natural')) + $spacing * (count($widths) - 1)];
    }

    /**
     * Where each child lies in a width, or on one line with none told, and how high the lines are together.
     *
     * @return array{places: list<array{GtkWidget, GdkRectangle}>, height: int}
     */
    private static function arrange(GtkBox $box, int $spacing, int $width): array
    {
        $places = [];
        [$x, $y, $line] = [0, 0, 0];

        foreach (self::shown($box) as $child) {
            ['minimum' => $least, 'natural' => $wide] = $child->measure(GtkOrientation::HORIZONTAL, -1);
            // One wider than a whole line is made as narrow as the line, if it can be.
            $wide = $width < 0 ? $wide : max($least, min($wide, $width));
            $high = $child->measure(GtkOrientation::VERTICAL, $wide)['natural'];

            if ($x > 0 && $width >= 0 && $x + $wide > $width) {
                [$x, $y, $line] = [0, $y + $line + $spacing, 0];
            }

            $places[] = [$child, new GdkRectangle($x, $y, $wide, $high)];
            $x += $wide + $spacing;
            $line = max($line, $high);
        }

        return ['places' => $places, 'height' => $y + $line];
    }

    /**
     * @return list<GtkWidget> the children that are not hidden, in order
     */
    private static function shown(GtkBox $box): array
    {
        $shown = [];

        for ($child = $box->getFirstChild(); !is_null($child); $child = $child->getNextSibling()) {
            if ($child->getVisible()) {
                $shown[] = $child;
            }
        }

        return $shown;
    }
}
