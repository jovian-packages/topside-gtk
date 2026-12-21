<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkWidget;
use GtkOverlay;
use GtkPicture;
use GtkMediaFile;
use GtkOrientation;
use Surface\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;
use Jovian\UIToolkits\GTK\UI\Concerns\PlaysWithMediaFile;

/**
 * A video: a GtkVideo, which has GTK's controls over its picture, or a GtkPicture of the stream when it
 * has none. Its picture is 320 by 180 until its style or its container gives it a size.
 *
 * Either one asks for the size of the film, so it lies over an empty box that asks for the widget's.
 */
class GTKVideo extends TKVideo
{
    use PlaysWithMediaFile;

    protected GtkOverlay $widget;

    protected \GtkVideo|GtkPicture $screen;

    public function native(): GtkOverlay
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
        $this->widget = GtkOverlay::new();
        $this->widget->setChild(GtkBox::new(GtkOrientation::VERTICAL, 0));
        $this->screen = $this->makeScreen(false);
        $this->widget->addOverlay($this->screen);
        $this->holdSize();
    }

    protected function applyControls(bool $controls): void
    {
        $this->showStream(null);
        $this->widget->removeOverlay($this->screen);
        $this->screen = $this->makeScreen($controls);
        $this->widget->addOverlay($this->screen);
        $this->showStream($this->stream);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function showStream(?GtkMediaFile $stream): void
    {
        if ($this->screen instanceof \GtkVideo) {
            $this->screen->setMediaStream($stream);
        } else {
            $this->screen->setPaintable($stream);
        }
    }

    private function makeScreen(bool $controls): GtkWidget
    {
        if ($controls) {
            $screen = \GtkVideo::new();
            $screen->setAutoplay(false);
        } else {
            $screen = GtkPicture::new();
        }

        return $screen;
    }

    /**
     * Holds the widget at its natural size unless its style gives it another. An axis that fills may be
     * any size.
     */
    private function holdSize(): void
    {
        $style = $this->style();
        $fill = $style->fill;
        $width = (($fill === Fill::BOTH) || ($fill === Fill::HORIZONTAL)) ? 0 : 320;
        $height = (($fill === Fill::BOTH) || ($fill === Fill::VERTICAL)) ? 0 : 180;
        $width = ($style->minSize?->width ?? 0) ?: min($width, ($style->maxSize?->width ?? 0) ?: $width);
        $height = ($style->minSize?->height ?? 0) ?: min($height, ($style->maxSize?->height ?? 0) ?: $height);

        $this->widget->setSizeRequest((int) $width ?: -1, (int) $height ?: -1);
    }
}
