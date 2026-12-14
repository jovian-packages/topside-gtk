<?php

namespace Jovian\UIToolkits\GTK\UI;

use NSRect;
use NSView;
use GtkBox;
use NSWindow;
use GBytes;
use GtkGLArea;
use GtkWidget;
use GdkTexture;
use GtkPicture;
use CairoRegion;
use GdkRectangle;
use GrapheneRect;
use GtkContentFit;
use GdkMacosSurface;
use GtkOrientation;
use GdkMemoryFormat;
use GdkMemoryTexture;
use GdkMemoryTextureBuilder;
use Surface\Toolkits\UI\TKCanvas;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;

/**
 * A widget hosting a drawing surface, made to suit the surface.
 *
 * A pixel surface gets a GtkPicture, the widget GTK shows a texture in, and a shader surface naming
 * opengl gets a GtkGLArea. GTK draws both with the rest of the window, so they are clipped and drawn
 * over as the layout says, and neither has a handle to give: GTK owns the texture and the GL context.
 *
 * GTK 4 makes no child windows, so a shader surface that names no graphics API has no handle of GTK's
 * to be given. On macOS, where the AppKit extension is loaded, it is given the layer of a view laid
 * over the widget in the window GDK made, which is how a toolkit makes a child of its own there. The
 * view is moved to where the widget is every turn, and nothing of GTK's is drawn over it. Elsewhere
 * such a surface is refused.
 *
 * Pixels a pixel surface is handed are shown as a memory texture on the picture, stretched to fill
 * it. GDK copies the bytes when the texture is made, so the pixels handed over are read only while it
 * is made. On GTK 4.16 and newer the texture is built over the one shown before, with the changed
 * rectangles as its update region, so GTK uploads only what changed.
 */
class GTKCanvas extends TKCanvas implements OutputsPixels
{
    protected GtkWidget $widget;

    /** The texture the picture shows; null until pixels are first shown. */
    private ?GdkTexture $shown = null;

    /** Builds each texture over the one shown before, on GTK 4.16 and newer; null elsewhere. */
    private ?GdkMemoryTextureBuilder $builder = null;

    /**
     * The view laid over the widget for a shader surface that names no graphics API; null for any
     * other canvas, and until the widget is in a window.
     */
    protected ?NSView $overlay = null;

    public function native(): GtkWidget
    {
        return $this->widget;
    }

    /**
     * The view a shader surface with no graphics API named is drawn on, or null.
     */
    public function overlay(): ?NSView
    {
        return $this->overlay;
    }

    /**
     * A picture for a pixel surface, a GL area for opengl, and for anything else a box that only takes
     * its place in the layout. The picture fills the place the layout gives it and asks for no size of
     * its own, so a texture shown in it never grows the canvas.
     */
    protected function bootstrapNative(): void
    {
        $surface = $this->hosted();

        $this->widget = match (true) {
            $surface instanceof PixelSurface => GtkPicture::new(),
            ($surface instanceof ShaderSurface) && ($surface->api === 'opengl') => GtkGLArea::new(),
            default => GtkBox::new(GtkOrientation::HORIZONTAL, 0),
        };

        if ($this->widget instanceof GtkPicture) {
            $this->widget->setContentFit(GtkContentFit::FILL);
            $this->widget->setCanShrink(true);
        }
    }

    protected function unsuited(DrawingSurface $surface): ?string
    {
        $results = null;

        if ($surface instanceof ShaderSurface) {
            if (is_null($surface->api)) {
                $results = $this->laysAView() ? null : 'GTK makes no child window to give a handle from on this system';
            } elseif ($surface->api !== 'opengl') {
                $results = "GTK has no widget for [{$surface->api}]";
            }
        }

        return $results;
    }

    /**
     * A widget is measured, and a view laid over it, once it is on screen in its window.
     */
    protected function realized(): bool
    {
        return $this->widget->getMapped();
    }

    /**
     * The widget's size in pixels and its surface's pixels per point. A view laid over the widget is
     * first moved to where the widget is now. A pixel surface is told the format the canvas shows
     * pixels in.
     */
    protected function measure(): SurfaceGeometry
    {
        $this->placeOverlay();

        $scale = $this->widget->getNative()?->getSurface()?->getScale() ?? (float) $this->widget->getScaleFactor();

        return new SurfaceGeometry(
            (int) round($this->widget->getWidth() * $scale),
            (int) round($this->widget->getHeight() * $scale),
            $scale,
            ($this->drawingSurface() ?? $this->hosted()) instanceof PixelSurface ? PixelFormat::ARGB8888 : null,
        );
    }

    /**
     * Shows the pixels as a memory texture on the picture. ARGB8888 is GDK's B8G8R8A8, premultiplied as
     * a painter paints it. On GTK 4.16 and newer the texture is built over the one shown before at the
     * same size, with the changed rectangles as its update region; with no rectangle, or at a new size,
     * all of it is new.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();

        if (is_null($geometry) || !($this->widget instanceof GtkPicture)) {
            return false;
        }

        [$width, $height] = [$geometry->width, $geometry->height];
        $format = GdkMemoryFormat::B8G8R8A8_PREMULTIPLIED;
        $bytes = GBytes::new($pixels->address, $pixels->pitch * $height);

        if (is_null($bytes)) {
            return false;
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
            return false;
        }

        $this->widget->setPaintable($texture);
        $this->shown = $texture;

        return true;
    }

    /**
     * A picture and a GL area are given neither a handle nor memory. A shader surface with no graphics
     * API named is given the layer of a view laid over the widget, in the NSWindow of the widget's
     * GdkSurface; with no such window there is nothing to give it.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        if (!($surface instanceof ShaderSurface) || !is_null($surface->api)) {
            return new SurfaceBacking();
        }

        if (is_null($this->overlay)) {
            $gdk = $this->widget->getNative()?->getSurface();
            $content = ($this->laysAView() && ($gdk instanceof GdkMacosSurface))
                ? NSWindow::fromPointer($gdk->getNativeWindow())->contentView()
                : null;

            if ($content) {
                $view = NSView::initWithFrame(new NSRect(0, 0, 0, 0));
                $view->setWantsLayer(true);
                $content->addSubview($view);

                $this->overlay = $view;
                $this->placeOverlay();
            }
        }

        $layer = $this->overlay?->layer();

        return $layer ? new SurfaceBacking(new NativeHandle(NativeHandleKind::COCOA_LAYER, $layer->pointer())) : null;
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
        $this->overlay?->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function destroyNative(): void
    {
        if ($this->widget instanceof GtkPicture) {
            $this->widget->setPaintable(null);
        }

        $this->shown = null;
        $this->builder = null;
        $this->overlay?->removeFromSuperview();
        $this->overlay = null;
        $this->widget->setVisible(false);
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

    /**
     * Whether a view can be laid over a widget here: on macOS, with the AppKit extension loaded.
     */
    private function laysAView(): bool
    {
        return (PHP_OS_FAMILY === 'Darwin') && extension_loaded('appkit');
    }

    /**
     * Moves the view to the widget's place in its window. GTK gives the widget's box from the top left
     * of its surface; AppKit counts a view's rows from the bottom unless the view above it is flipped.
     */
    private function placeOverlay(): void
    {
        $native = $this->widget->getNative();
        $content = $this->overlay?->superview();
        $bounds = null;

        if ($content && ($native instanceof GtkWidget) && $this->widget->computeBounds($native, $bounds) && ($bounds instanceof GrapheneRect)) {
            $native->getSurfaceTransform($left, $top);

            $x = $bounds->origin->x + $left;
            $y = $bounds->origin->y + $top;

            if (!$content->isFlipped()) {
                $y = $content->bounds()->height - $y - $bounds->size->height;
            }

            $this->overlay->setFrame(new NSRect($x, $y, $bounds->size->width, $bounds->size->height));
        }
    }
}
