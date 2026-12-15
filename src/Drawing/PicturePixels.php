<?php

namespace Jovian\UIToolkits\GTK\Drawing;

use GBytes;
use GdkTexture;
use GtkPicture;
use CairoRegion;
use GdkRectangle;
use GtkContentFit;
use GdkMemoryFormat;
use GdkMemoryTexture;
use GdkMemoryTextureBuilder;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;

/**
 * Shows pixels as a memory texture on a picture, for a canvas and a staged window alike.
 *
 * GDK copies the bytes when the texture is made, so the pixels handed over are read only while it is
 * made. On GTK 4.16 and newer the texture is built over the one shown before, with the changed
 * rectangles as its update region, so GTK uploads only what changed; below it all of it is uploaded.
 */
class PicturePixels
{
    /** The texture the picture shows; null until pixels are first shown. */
    private ?GdkTexture $shown = null;

    /** Builds each texture over the one shown before, on GTK 4.16 and newer; null elsewhere. */
    private ?GdkMemoryTextureBuilder $builder = null;

    /**
     * A picture made to show a pixel surface's frames: it fills the place it is given and asks for no
     * size of its own, so a texture shown in it never grows what holds it.
     */
    public static function picture(): GtkPicture
    {
        $picture = GtkPicture::new();
        $picture->setContentFit(GtkContentFit::FILL);
        $picture->setCanShrink(true);

        return $picture;
    }

    /**
     * Shows the pixels on the picture. ARGB8888 is GDK's B8G8R8A8, premultiplied as a painter paints it.
     * On GTK 4.16 and newer the texture is built over the one shown before at the same size, with the
     * changed rectangles as its update region; with no rectangle, or at a new size, all of it is new.
     * Answers why nothing was shown, or null.
     */
    public function show(GtkPicture $picture, SurfaceGeometry $geometry, PixelMemory $pixels, Rect ...$changed): ?string
    {
        [$width, $height] = [$geometry->width, $geometry->height];
        $format = GdkMemoryFormat::B8G8R8A8_PREMULTIPLIED;
        $bytes = GBytes::new($pixels->address, $pixels->pitch * $height);

        if (is_null($bytes)) {
            return 'GLib made no bytes of the pixels';
        }

        if ($this->buildsOverTheLast()) {
            $over = (!is_null($this->shown) && ($this->shown->getWidth() === $width) && ($this->shown->getHeight() === $height) && ($changed !== []))
                ? $this->shown
                : null;

            $this->builder ??= GdkMemoryTextureBuilder::new();
            $this->builder->setBytes($bytes);
            $this->builder->setWidth($width);
            $this->builder->setHeight($height);
            $this->builder->setFormat($format);
            $this->builder->setStride($pixels->pitch);
            $this->builder->setUpdateTexture($over);
            $this->builder->setUpdateRegion(is_null($over) ? null : $this->region($changed, $width, $height));

            $texture = $this->builder->build();
        } else {
            $texture = GdkMemoryTexture::new($width, $height, $format, $bytes, $pixels->pitch);
        }

        if (is_null($texture)) {
            return 'GDK made no texture of the pixels';
        }

        $picture->setPaintable($texture);
        $this->shown = $texture;

        return null;
    }

    /**
     * Takes the texture off the picture and lets go of it and the builder.
     */
    public function release(GtkPicture $picture): void
    {
        $picture->setPaintable(null);
        $this->shown = null;
        $this->builder = null;
    }

    /**
     * Whether a texture can be built over the one shown before: GTK 4.16 and newer, with the builder
     * bound.
     */
    private function buildsOverTheLast(): bool
    {
        $major = gtk_get_major_version();

        return class_exists(GdkMemoryTextureBuilder::class) && (($major > 4) || (($major === 4) && (gtk_get_minor_version() >= 16)));
    }

    /**
     * The changed rectangles as one region of whole pixels inside the texture, counted from the top
     * left. A rectangle's edges are widened to the pixels they touch.
     *
     * @param list<Rect> $changed
     */
    private function region(array $changed, int $width, int $height): CairoRegion
    {
        $region = CairoRegion::create();

        foreach ($changed as $rect) {
            $left = max(0, (int) floor($rect->x));
            $top = max(0, (int) floor($rect->y));
            $right = min($width, (int) ceil($rect->x + $rect->width));
            $bottom = min($height, (int) ceil($rect->y + $rect->height));

            if (($right > $left) && ($bottom > $top)) {
                $region->unionRectangle(new GdkRectangle($left, $top, $right - $left, $bottom - $top));
            }
        }

        return $region;
    }
}
