<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use GtkBox;
use GtkAlign;
use GtkWidget;
use GtkOrientation;
use GtkCustomLayout;
use GtkSizeRequestMode;
use Surface\Contracts\Toolkits\UI\Style;

/**
 * A box that holds one widget to its style's shape and most size, which GTK has no style for.
 *
 * GTK asks a widget how high it is at a width as it lays a page out, and the box's layout manager
 * answers for the widget in it. So the size is right in the pass that lays the page out, and is
 * worked out again only when GTK lays out again. The box stands in the widget's place among its
 * parent's children; the widget keeps its own layout, margin, look and signals.
 */
final class WidgetHolder
{
    public readonly GtkBox $widget;

    private readonly HeldSize $size;

    public function __construct(GtkWidget $native, Style $style)
    {
        $this->size = $size = new HeldSize($style);
        $this->widget = GtkBox::new(GtkOrientation::HORIZONTAL, 0);

        // The holder places the widget, so the widget takes the whole of the place it is given.
        $native->setHalign(GtkAlign::FILL);
        $native->setValign(GtkAlign::FILL);
        $this->widget->append($native);
        $this->widget->setVisible($native->getVisible());

        // A hidden widget takes no room, nor may its holder: its parent's spacing would show. The
        // holder is found through the widget, so the widget does not keep its holder alive.
        g_signal_connect($native, 'notify::visible', static function (GtkWidget $native): void {
            $native->getParent()?->setVisible($native->getVisible());
        });

        $this->widget->setLayoutManager(GtkCustomLayout::new(
            static fn (GtkWidget $holder): GtkSizeRequestMode => $size->mode(),
            static function (GtkWidget $holder, GtkOrientation $orientation, int $forSize, int &$minimum, int &$natural) use ($size): void {
                $held = $holder->getFirstChild();
                [$minimum, $natural] = is_null($held) ? [0, 0] : $size->measure($held, $orientation, $forSize);
            },
            static function (GtkWidget $holder, int $width, int $height) use ($size): void {
                $held = $holder->getFirstChild();
                if (!is_null($held) && $held->getVisible()) {
                    $held->sizeAllocate($size->placed($held, $width, $height), -1);
                }
            },
        ));
    }

    /**
     * Holds the widget to $style from the next layout on.
     */
    public function hold(Style $style): void
    {
        $this->size->style = $style;
        $this->widget->getLayoutManager()?->layoutChanged();
    }
}
