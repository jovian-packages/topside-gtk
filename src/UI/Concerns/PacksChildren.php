<?php

namespace Jovian\UIToolkits\GTK\UI\Concerns;

use GtkBox;
use GtkWidget;
use GtkOrientation;
use Surface\Toolkits\UI\TKSpacer;
use Surface\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\Insets;
use Surface\Contracts\Toolkits\UI\Justify;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitAPI;

/**
 * How a column, a row or a scroll view's content packs its children, over a GtkBox.
 *
 * GTK passes a child's wish to expand up to every box around it, so one spacer deep in a page
 * would stretch each row and column above it. The box is told outright that it does not expand,
 * which ends that; it expands only when its own style fills.
 *
 * Padding is the box's CSS padding, so the margin its style gives it stays its own. Children are
 * held in the middle or at the end of the axis by a box that takes the spare room before them,
 * and one after them for the middle.
 */
trait PacksChildren
{
    use HoldsChildren;

    /** The box that takes the spare room before the children, when they are not held at the start. */
    protected ?GtkBox $lead = null;

    /** The box that takes the spare room after the children, when they are held in the middle. */
    protected ?GtkBox $trail = null;

    /** The CSS class that carries the padding, while there is any. */
    protected ?string $paddingClass = null;

    abstract protected function box(): GtkBox;

    protected function makeBox(GtkOrientation $orientation, int $spacing): GtkBox
    {
        $box = GtkBox::new($orientation, $spacing);
        $box->setHexpand(false);
        $box->setVexpand(false);

        return $box;
    }

    protected function packPadding(Insets $padding): void
    {
        $box = $this->box();
        if (!is_null($this->paddingClass)) {
            $box->removeCssClass($this->paddingClass);
            $this->paddingClass = null;
        }

        $api = $this->kit->api();
        if ($api instanceof GTKToolkitAPI && ($padding->top > 0 || $padding->right > 0 || $padding->bottom > 0 || $padding->left > 0)) {
            $this->paddingClass = $api->cssClass("padding: {$padding->top}px {$padding->right}px {$padding->bottom}px {$padding->left}px;");
            $box->addCssClass($this->paddingClass);
        }
    }

    protected function packJustify(Justify $justify, bool $down): void
    {
        $box = $this->box();
        foreach ([$this->lead, $this->trail] as $filler) {
            if (!is_null($filler)) {
                $box->remove($filler);
            }
        }
        $this->lead = $this->trail = null;

        if ($justify !== Justify::START) {
            $this->lead = $this->filler($down);
            $box->prepend($this->lead);
        }
        if ($justify === Justify::CENTER) {
            $this->trail = $this->filler($down);
            $box->append($this->trail);
        }
    }

    protected function packChild(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof GtkWidget) {
            $box = $this->box();
            $box->append($native);
            if (!is_null($this->trail)) {
                $box->reorderChildAfter($this->trail, $native);
            }

            // Each child is placed by its own style and by what holds it; a box that gains a spacer takes the room along its axis.
            $api = $this->kit->api();
            if ($api instanceof GTKToolkitAPI) {
                $api->place($child);
                if ($child instanceof TKSpacer) {
                    $api->place($this);
                }
            }
        }
    }

    protected function unpackChild(TKPrimitive $child): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof GtkWidget) {
            $this->box()->remove($native);
        }
    }

    /**
     * @param list<TKPrimitive> $ordered the children in their new order
     */
    protected function repackChild(TKPrimitive $child, int $index, array $ordered): void
    {
        $native = $this->widgetOf($child);
        if ($native instanceof GtkWidget) {
            $previous = $index > 0 ? $this->widgetOf($ordered[$index - 1]) : $this->lead;
            $this->box()->reorderChildAfter($native, $previous instanceof GtkWidget ? $previous : null);
        }
    }

    private function filler(bool $down): GtkBox
    {
        $filler = GtkBox::new(GtkOrientation::HORIZONTAL, 0);
        $filler->setHexpand(!$down);
        $filler->setVexpand($down);

        return $filler;
    }
}
