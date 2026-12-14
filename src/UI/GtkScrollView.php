<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKScrollView;
use Surface\Toolkits\UI\TKPrimitive;

class GTKScrollView extends TKScrollView
{
    protected \GtkScrolledWindow $widget;

    public function native(): \GtkScrolledWindow { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkScrolledWindow::new();
        $this->widget->setPolicy(
            $this->horizontal ? \GtkPolicyType::AUTOMATIC : \GtkPolicyType::NEVER,
            $this->vertical ? \GtkPolicyType::AUTOMATIC : \GtkPolicyType::NEVER,
        );
        $vadj = $this->widget->getVadjustment();
        if (!is_null($vadj)) {
            g_signal_connect($vadj, 'value-changed', function () use ($vadj): void {
                $this->scrolled(0, (int) round($vadj->getValue()), (int) round($vadj->getPageSize()), (int) round($vadj->getPageSize()));
            });
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }

    protected function attachChildNative(TKPrimitive $child): void
    {
        $native = $child->native();
        if ($native instanceof \GtkWidget) {
            $this->widget->setChild($native);
        }
    }

    protected function detachChildNative(TKPrimitive $child): void
    {
        if ($this->widget->getChild() === $child->native()) {
            $this->widget->setChild(null);
        }
    }

    protected function reorderChildNative(TKPrimitive $child, int $index): void { $this->attachChildNative($child); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
