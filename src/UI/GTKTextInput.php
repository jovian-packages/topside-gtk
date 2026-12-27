<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKTextInput;

class GTKTextInput extends TKTextInput
{
    protected \GtkEntry $widget;

    public function native(): \GtkEntry { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkEntry::new();
        $this->widget->getBuffer()->setText($this->value, -1);
        if (!is_null($this->placeholder)) {
            $this->widget->setPlaceholderText($this->placeholder);
        }
        g_signal_connect($this->widget, 'activate', function (): void {
            $this->submitted($this->widget->getBuffer()->getText());
        });
        g_signal_connect($this->widget, 'changed', function (): void {
            $this->changed($this->widget->getBuffer()->getText());
        });
    }

    protected function applyValue(string $value): void { $this->widget->getBuffer()->setText($value, -1); }
    protected function applyPlaceholder(?string $placeholder): void { $this->widget->setPlaceholderText($placeholder); }
    protected function applySecret(bool $secret): void { $this->widget->setVisibility(!$secret); }
    protected function applyBorderless(bool $borderless): void { $this->widget->setHasFrame(!$borderless); }

    protected function applySearch(bool $search): void
    {
        $this->widget->setIconFromIconName(\GtkEntryIconPosition::PRIMARY, $search ? 'system-search-symbolic' : null);
        // GTK takes an icon for a button, which the keyboard can stop on; this one only says what the field is for.
        g_object_set_property($this->widget, 'primary-icon-activatable', false);
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
