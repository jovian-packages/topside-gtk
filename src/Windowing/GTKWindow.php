<?php

namespace Jovian\UIToolkits\GTK\Windowing;

use Surface\Windowing\Window;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceBacking;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\HybridWindowState;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\StateMachines\StagedWindowState;
use Surface\Contracts\Windowing\StateMachines\WindowState;

class GTKWindow extends Window implements MixedFunctionWindow
{
    protected ?\GtkWindow $window = null;

    public function toolkit(): string
    {
        return 'gtk';
    }

    public function nativeWindow(): ?\GtkWindow
    {
        return $this->status() === ProvisioningStatus::HYBRID ? $this->window : null;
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

            if($window && $api->showWindow($window))
            {
                $this->window = $window;
                $this->title = $options->title;
                g_signal_connect($window, 'close-request', function (): bool {
                    $this->closeRequested();

                    return true;
                });
                $results = $this->provisioned($becomes);

                if(!$results)
                {
                    $api->closeWindow($window);
                    $this->window = null;
                }
            }
            else
            {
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

    protected function applyTitle(string $title): void
    {
        $this->window?->setTitle($title);
    }

    protected function readFocused(): bool
    {
        return $this->window?->isActive() ?? false;
    }

    protected function measure(): SurfaceGeometry
    {
        return $this->api()->measure($this->window);
    }

    /**
     * GTK lends no pixel memory, so every surface is given the native handle of the window's GdkSurface.
     */
    protected function back(DrawingSurface $surface): ?SurfaceBacking
    {
        $handle = $this->api()->nativeHandle($this->window);

        return $handle ? new SurfaceBacking($handle) : null;
    }

    private function api(): GTKWindowingAPI
    {
        /** @var GTKWindowingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }
}
