<?php

namespace Jovian\UIToolkits\GTK\Windowing;

use GSimpleAction;
use Voyager\Contracts\IOPools\LoopResource;
use Surface\Contracts\Toolkits\ToolkitWindowFactory;
use Jovian\UIToolkits\GTK\Actions\macOS\RemoveDockIcon;
use Surface\Windowing\WindowingLibraryConnectionBridge;

class GTKWindowBridge extends WindowingLibraryConnectionBridge implements ToolkitWindowFactory
{
    protected bool $initialized = false;

    /** The app.quit action given to the application for a staged window; null when none was given. */
    private ?GSimpleAction $quit = null;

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
            $this->releaseQuit();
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

    /**
     * On macOS, gives the application the app.quit action GTK runs for Cmd+Q, the application menu's
     * Quit and the Dock's Quit, when nothing has given it one, and the action raises a close request on
     * each window. With no such action GTK's application delegate lets AppKit end the process at once,
     * and the application's shutdown never runs (gtkapplication-quartz.c, applicationShouldTerminate:).
     * A menu bar that has a Quit of its own gives the application that one instead.
     */
    public function provideQuit(): void
    {
        $application = GTKWindowingAPI::application();

        if($application && is_null($this->quit) && !$application->hasAction('quit'))
        {
            $action = GSimpleAction::new('quit', null);
            g_signal_connect($action, 'activate', function (): void {
                foreach(array_values($this->windows) as $window)
                {
                    $window->closeRequested();
                }
            });

            $application->addAction($action);
            $this->quit = $action;
        }
    }

    /**
     * Takes away the app.quit action provideQuit() gave, unless a menu bar has since given its own.
     */
    private function releaseQuit(): void
    {
        $application = GTKWindowingAPI::application();

        if($this->quit && $application && ($application->lookupAction('quit')?->pointer() == $this->quit->pointer()))
        {
            $application->removeAction('quit');
        }

        $this->quit = null;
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
