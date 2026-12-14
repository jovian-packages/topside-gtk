<?php

namespace Jovian\UIToolkits\GTK\Windowing;

use Voyager\Contracts\IOPools\LoopResource;
use Surface\Contracts\Toolkits\ToolkitWindowFactory;
use Jovian\UIToolkits\GTK\Actions\macOS\RemoveDockIcon;
use Surface\Windowing\WindowingLibraryConnectionBridge;

class GTKWindowBridge extends WindowingLibraryConnectionBridge implements ToolkitWindowFactory
{
    protected bool $initialized = false;

    public function bringOnline(): bool
    {
        $results = false;

        if($this->occupied())
        {
            $results = true;
        }
        elseif($this->api->checkInit())
        {
            $this->api->applyColorScheme((string) ($this->app['config']['ui-toolkits.libraries.gtk.color_scheme'] ?? 'auto'));
            $this->api->joinApplication((string) ($this->app['config']['app.id'] ?? 'com.venusian.app'));
            $results = $this->occupy(true);
        }
        else
        {
            $this->logFailure('GTK did not come online: it could not be initialized, which happens when no display can be opened.');
        }

        return $results;
    }

    public function takeOffline(): bool
    {
        $results = false;

        if(!$this->windowsProvisioned())
        {
            $this->releaseSleeper();
            $this->occupy(false);
            $results = true;
            RemoveDockIcon::run();
        }
        else
        {
            $this->logFailure('GTK did not go offline: it still has a window open.');
        }

        return $results;
    }

    public function getEngine(): string
    {
        return 'gtk';
    }

    protected function factoryWindow(string $name): GTKWindow
    {
        return new GTKWindow($name, $this);
    }

    protected function makeResource(?int $descriptor): LoopResource
    {
        return new GTKSleeper($this, $this->requireDescriptor($descriptor, 'GTK'));
    }

    protected function commitLibrary(float $wait): void
    {
        $this->api->processEvents($wait);
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new GTKWindowingAPI();
    }
}
