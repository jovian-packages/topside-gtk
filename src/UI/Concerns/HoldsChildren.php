<?php

namespace Jovian\UIToolkits\GTK\UI\Concerns;

use Closure;
use GtkWidget;
use Surface\Toolkits\UI\TKPrimitive;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitAPI;

/**
 * How a container of this package has its children's widgets: each child stands in it as its own
 * widget, or as the holder that keeps that widget to a shape or a most size.
 */
trait HoldsChildren
{
    /** The widget that stands for a child in this container, or null when it has none of GTK's. */
    protected function widgetOf(TKPrimitive $child): ?GtkWidget
    {
        $api = $this->kit->api();
        $native = $child->native();

        return $api instanceof GTKToolkitAPI ? $api->outer($child) : ($native instanceof GtkWidget ? $native : null);
    }

    /**
     * Takes a child's widget out, runs $change, which gives the child another to stand for it, and
     * puts that one in the same place.
     */
    public function restand(TKPrimitive $child, Closure $change): void
    {
        $index = array_search($child, array_values($this->children), true);
        if ($index === false) {
            return;
        }

        $this->quietly(function () use ($child, $change, $index): void {
            $this->detachChildNative($child);
            $change();
            $this->attachChildNative($child);
            if ($index < count($this->children) - 1) {
                $this->reorderChildNative($child, $index);
            }
        });
    }
}
