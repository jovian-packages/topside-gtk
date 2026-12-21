<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkMediaFile;
use GtkMediaControls;
use Surface\Toolkits\UI\TKAudio;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;
use Jovian\UIToolkits\GTK\UI\Concerns\PlaysWithMediaFile;

/**
 * A recording: GTK's row of media controls. Without controls it is hidden, which takes it out of its row
 * or column, and still plays.
 */
class GTKAudio extends TKAudio
{
    use PlaysWithMediaFile;

    protected GtkMediaControls $widget;

    public function native(): GtkMediaControls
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
        $this->widget = GtkMediaControls::new(null);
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

    protected function showStream(?GtkMediaFile $stream): void
    {
        $this->widget->setMediaStream($stream);
    }

    /**
     * Holds the row 320 wide unless its style gives it another width or fills. GTK gives it its height.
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
