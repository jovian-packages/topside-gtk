<?php

namespace Jovian\UIToolkits\GTK\Windowing;

use GtkPicture;
use Surface\Windowing\Window;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\OutputsPixels;
use Surface\Contracts\Drawing\Commands\Rect;
use Jovian\UIToolkits\GTK\Drawing\PicturePixels;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\HybridWindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\StagedWindowState;
use Surface\Contracts\Windowing\StateMachines\WindowState;

class GTKWindow extends Window implements MixedFunctionWindow, OutputsPixels
{
    protected ?\GtkWindow $window = null;

    /** The window's child when it is staged for a pixel surface, which its frames are shown on. */
    protected ?GtkPicture $picture = null;

    /** Shows the pixels a pixel surface is handed on the picture. */
    protected ?PicturePixels $pixels = null;

    public function toolkit(): string
    {
        return 'gtk';
    }

    public function nativeWindow(): ?\GtkWindow
    {
        return $this->status() === ProvisioningStatus::HYBRID ? $this->window : null;
    }

    /**
     * The picture a window staged for a pixel surface shows its frames on; null for any other window.
     */
    public function picture(): ?GtkPicture
    {
        return $this->picture;
    }

    public function stage(WindowOptions $options = new WindowOptions()): static
    {
        $this->provision($options, new StagedWindowState($this->drawingSurface()), 'stage');

        return $this;
    }

    public function open(WindowOptions $options = new WindowOptions()): bool
    {
        return $this->provision($options, new HybridWindowState(), 'open');
    }

    /**
     * Makes the library's window and shows it, which staging and opening both start with.
     *
     * @param WindowState $becomes the state the window takes when it is made
     * @param string $asked what was asked of the window, for the log when it is refused
     */
    private function provision(WindowOptions $options, WindowState $becomes, string $asked): bool
    {
        $results = false;
        $refusal = $this->refusal($options, $asked == 'open') ?? $this->api()->unsuited($becomes->surface);

        if($refusal)
        {
            $this->bridge->logFailure("GTK did not {$asked} window [{$this->name}]: {$refusal}.");
        }
        else
        {
            $api = $this->api();
            $window = $api->createWindow($options);

            if($window && ($becomes->surface instanceof PixelSurface))
            {
                // GTK lends a window no pixel memory, so its frames are shown on a picture it holds.
                $this->picture = PicturePixels::picture();
                $this->pixels = new PicturePixels();
                $window->setChild($this->picture);
            }

            if($window && $api->showWindow($window))
            {
                $this->window = $window;
                $this->title = $options->title;
                g_signal_connect($window, 'close-request', function (): bool {
                    $this->closeRequested();

                    return true;
                });
                $results = $this->provisioned($becomes);

                if($results && ($asked == 'stage'))
                {
                    /** @var GTKWindowBridge $bridge */
                    $bridge = $this->bridge;
                    $bridge->provideQuit();
                }

                if(!$results)
                {
                    $this->releasePicture();
                    $api->closeWindow($window);
                    $this->window = null;
                }
            }
            else
            {
                $this->releasePicture();

                if($window)
                {
                    $api->closeWindow($window);
                }

                $this->bridge->logFailure("GTK did not {$asked} window [{$this->name}]: it did not come on screen.");
            }
        }

        return $results;
    }

    public function close(): static
    {
        if($this->window)
        {
            $this->runBeforeClose();
            // A painter prepared on the window lets it go before GTK destroys the window under it.
            $this->waitForPainters();
            $this->releasePicture();

            if($this->api()->closeWindow($this->window))
            {
                $this->window = null;
                $this->unprovisioned();
            }
            else
            {
                $this->bridge->logFailure("GTK did not close window [{$this->name}]: it is still on screen.");
            }
        }

        return $this;
    }

    /**
     * The window GTK made while it is up, which a key controller listens on; null otherwise.
     */
    public function gtkWindow(): ?\GtkWindow
    {
        return $this->window;
    }

    /**
     * The widget whose area is the window's content, which a pointer controller listens on, so its
     * positions start at the content's corner and not at the title bar GTK draws: the picture of a
     * staged surface, or the window's child; the window itself when it has none.
     */
    public function content(): ?\GtkWidget
    {
        return $this->picture ?? $this->window?->getChild() ?? $this->window;
    }

    protected function applyTitle(string $title): void
    {
        $this->window?->setTitle($title);
    }

    protected function readFocused(): bool
    {
        return $this->window?->isActive() ?? false;
    }

    /**
     * The window's size in pixels and its pixels per point. A window staged for a pixel surface is
     * measured by its picture, the part of the window its frames are shown on, and the surface is told
     * the format the window shows pixels in. A picture measures 0 until GTK has laid it out, a few turns
     * after the window is shown.
     */
    protected function measure(): SurfaceGeometry
    {
        $geometry = $this->api()->measure($this->window);

        return $this->picture
            ? new SurfaceGeometry(
                (int) round($this->picture->getWidth() * $geometry->scale),
                (int) round($this->picture->getHeight() * $geometry->scale),
                $geometry->scale,
                PixelFormat::ARGB8888,
            )
            : $geometry;
    }

    /**
     * Shows the changed rectangles on the window's picture; with no rectangle, or at a new size, all of
     * the pixels. What could not be shown is logged with its reason.
     */
    public function output(PixelMemory $pixels, Rect ...$changed): bool
    {
        $geometry = $this->drawingSurface()?->geometry();
        $refusal = match (true) {
            is_null($geometry) => 'it hosts no surface',
            is_null($this->picture) || is_null($this->pixels) => 'it was not staged for a pixel surface',
            default => $this->pixels->show($this->picture, $geometry, $pixels, ...$changed),
        };

        if ($refusal) {
            $this->logFailure("Window [{$this->name}] showed no frame: {$refusal}.");
        }

        return is_null($refusal);
    }

    /**
     * GTK lends no pixel memory, so every surface is given the native handle of the window's GdkSurface.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        $handle = $this->api()->nativeHandle($this->window);

        return $handle ? new SurfaceBacking($handle) : null;
    }

    /**
     * Takes the last frame off the picture and lets go of the picture.
     */
    private function releasePicture(): void
    {
        if($this->picture)
        {
            $this->pixels?->release($this->picture);
        }

        $this->picture = null;
        $this->pixels = null;
    }

    private function api(): GTKWindowingAPI
    {
        /** @var GTKWindowingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }
}
