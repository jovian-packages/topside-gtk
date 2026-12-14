<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKLink;

class GTKLink extends TKLink
{
    protected \GtkLinkButton $widget;

    protected bool $nativeOpensLink = true;

    public function native(): \GtkLinkButton { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkLinkButton::newWithLabel($this->url, $this->text);
        g_signal_connect($this->widget, 'activate-link', function (): bool {
            $this->clicked();

            return false;
        });
    }

    protected function applyText(string $text): void { $this->widget->setLabel($text); }
    protected function applyUrl(string $url): void { $this->widget->setUri($url); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
