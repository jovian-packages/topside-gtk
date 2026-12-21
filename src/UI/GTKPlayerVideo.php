<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkOverlay;
use GtkPicture;
use GtkContentFit;
use GtkOrientation;
use Surface\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Media\VideoFrame;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Jovian\UIToolkits\GTK\Drawing\PicturePixels;
use Jovian\UIToolkits\GTK\UI\Concerns\PlaysWithMediaPlayer;

/**
 * A video whose pictures come from a player, over the widget's controls. Its picture is 320 by 180 until
 * its style or its container gives it a size.
 *
 * A GtkPicture asks for the size of what it shows, so it lies over an empty box that asks for the
 * widget's.
 */
class GTKPlayerVideo extends TKVideo
{
    use PlaysWithMediaPlayer;

    protected GtkBox $widget;

    protected GtkOverlay $screen;

    protected GtkPicture $picture;

    private PicturePixels $pixels;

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
        $this->pixels = new PicturePixels();
        $this->picture = PicturePixels::picture();
        $this->picture->setContentFit(GtkContentFit::CONTAIN);

        $this->screen = GtkOverlay::new();
        $this->screen->setChild(GtkBox::new(GtkOrientation::VERTICAL, 0));
        $this->screen->addOverlay($this->picture);
        $this->screen->setVexpand(true);

        $this->widget = GtkBox::new(GtkOrientation::VERTICAL, 0);
        $this->widget->append($this->screen);
        $this->widget->append($this->makeBar());
        // Only the widget's own style says whether it fills what it is in.
        $this->widget->setVexpand(false);
        $this->bar->setVisible(false);
        $this->holdSize();
    }

    protected function applyControls(bool $controls): void
    {
        $this->bar->setVisible($controls);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function showFrame(?VideoFrame $frame): void
    {
        if (is_null($frame)) {
            $this->pixels->release($this->picture);
        } else {
            $this->pixels->show($this->picture, new SurfaceGeometry($frame->width(), $frame->height()), $frame->memory());
        }
    }

    /**
     * Holds the picture at its natural size along each axis that the style neither sizes nor fills.
     */
    private function holdSize(): void
    {
        $style = $this->style();
        $fill = $style->fill;
        $wide = ($fill === Fill::BOTH) || ($fill === Fill::HORIZONTAL) || (($style->minSize?->width ?? 0) > 0);
        $high = ($fill === Fill::BOTH) || ($fill === Fill::VERTICAL) || (($style->minSize?->height ?? 0) > 0);

        $this->screen->setSizeRequest(
            $wide ? -1 : (int) min(320, ($style->maxSize?->width ?? 0) ?: 320),
            $high ? -1 : (int) min(180, ($style->maxSize?->height ?? 0) ?: 180),
        );
    }
}
