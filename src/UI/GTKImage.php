<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkBox;
use GtkAlign;
use GtkOverflow;
use GtkContentFit;
use GtkOrientation;
use Surface\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\ImageScaling;

/**
 * A GtkPicture asks its layout for the size of its file, however it is scaled, so a small icon
 * from a large file would take the file's room. The picture therefore lies over an empty frame, in
 * a GtkOverlay that takes its size from the frame alone: scaled into its frame, the image is as
 * large as its style and its layout make that frame, and its file's size pushes nothing. Unscaled,
 * the picture is counted in the size again and keeps its own.
 */
class GTKImage extends TKImage
{
    protected \GtkOverlay $widget;

    protected GtkBox $frame;

    protected \GtkPicture $picture;

    public function native(): \GtkOverlay { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkOverlay::new();
        // What a cropped picture hangs over its frame is cut off, at the frame's corners when it has them.
        $this->widget->setOverflow(GtkOverflow::HIDDEN);
        $this->frame = GtkBox::new(GtkOrientation::HORIZONTAL, 0);
        $this->widget->setChild($this->frame);

        $this->picture = is_null($this->file) ? \GtkPicture::new() : \GtkPicture::newForFilename($this->file);
        $this->picture->setHalign(GtkAlign::FILL);
        $this->picture->setValign(GtkAlign::FILL);
        $this->widget->addOverlay($this->picture);
        $this->applyScaling($this->scaling);
    }

    protected function applyScaling(ImageScaling $scaling): void
    {
        $this->widget->setMeasureOverlay($this->picture, $scaling === ImageScaling::NONE);
        $this->picture->setCanShrink($scaling !== ImageScaling::NONE);
        $this->picture->setContentFit(match ($scaling) {
            ImageScaling::FIT => GtkContentFit::CONTAIN,
            ImageScaling::FILL => GtkContentFit::COVER,
            ImageScaling::STRETCH => GtkContentFit::FILL,
            ImageScaling::NONE => GtkContentFit::SCALE_DOWN,
        });
    }

    protected function applyFile(?string $file): void { $this->picture->setFilename($file); }
    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setSensitive($enabled); }
    protected function destroyNative(): void { $this->widget->hide(); }
}
