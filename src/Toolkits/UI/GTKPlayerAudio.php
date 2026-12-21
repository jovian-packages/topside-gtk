<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use Surface\Toolkits\UI\TKAudio;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Media\VideoFrame;
use Jovian\UIToolkits\GTK\UI\Concerns\PlaysWithMediaPlayer;

/**
 * A recording played by a player: the widget's row of controls. Without controls it is hidden, which
 * takes it out of its row or column, and still plays.
 */
class GTKPlayerAudio extends TKAudio
{
    use PlaysWithMediaPlayer;

    protected GtkBox $widget;

    public function native(): GtkBox
    {
        return $this->widget;
    }

    public function setStyle(Style $style): static
    {
        parent::setStyle($style);
        $this->holdSize();

        return $this;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = $this->makeBar();
        $this->widget->setVisible(false);
        $this->holdSize();
    }

    protected function applyControls(bool $controls): void
    {
        $this->applyVisible($this->isVisible());
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible && $this->controls);
    }

    protected function showFrame(?VideoFrame $frame): void {}

    /**
     * Holds the row 320 wide unless its style gives it another width or fills. Its controls give it its
     * height.
     */
    private function holdSize(): void
    {
        $style = $this->style();
        $width = (($style->fill === Fill::BOTH) || ($style->fill === Fill::HORIZONTAL)) ? 0 : 320;
        $width = ($style->minSize?->width ?? 0) ?: min($width, ($style->maxSize?->width ?? 0) ?: $width);
        $height = $style->minSize?->height ?? 0;

        $this->widget->setSizeRequest((int) $width ?: -1, (int) $height ?: -1);
    }
}
