<?php

namespace Jovian\UIToolkits\GTK\UI;

use Surface\Toolkits\UI\TKLabel;

class GTKLabel extends TKLabel
{
    protected \GtkLabel $widget;

    public function native(): \GtkLabel
    {
        return $this->widget;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkLabel::new($this->text);
    }

    protected function applyText(string $text): void
    {
        $this->widget->setText($text);
    }

    protected function applyRuns(array $runs): void
    {
        $parts = [];
        foreach ($runs as $run) {
            $chunk = htmlspecialchars($run->text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if (!is_null($run->color)) {
                $chunk = '<span foreground="'.$run->color->toHex().'">'.$chunk.'</span>';
            }
            if ($run->bold) {
                $chunk = '<b>'.$chunk.'</b>';
            }
            $parts[] = $chunk;
        }
        $this->widget->setMarkup(implode('', $parts));
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }
}
