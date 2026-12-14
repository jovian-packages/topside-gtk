<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKTextArea;

class GTKTextArea extends TKTextArea
{
    protected \GtkTextView $widget;

    public function native(): \GtkTextView { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkTextView::new();
        $buffer = $this->widget->getBuffer();
        $buffer->setText($this->value, -1);
        $this->widget->setEditable(!$this->readOnly);
        g_signal_connect($buffer, 'changed', function () use ($buffer): void {
            $text = $buffer->getText($buffer->getStartIter(), $buffer->getEndIter(), true);
            $this->changed($text ?? '');
        });
    }

    protected function applyValue(string $value): void { $this->widget->getBuffer()->setText($value, -1); }
    protected function applyReadOnly(bool $readOnly): void { $this->widget->setEditable(!$readOnly); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
