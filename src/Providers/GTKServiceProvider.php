<?php

namespace Jovian\UIToolkits\GTK\Providers;

use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitBridge;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;
use ReflectionException;
use Surface\Input\InputManager;
use Jovian\UIToolkits\GTK\Input\GTKInput;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class GTKServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigs();
        $this->registerSingletons();
        $this->registerInput();
    }

    public function boot(): void
    {
        $this->publishConfigs();
    }

    protected function configs(): array
    {
        $dir = dirname(__DIR__, 2).'/config';

        return array_map(fn($path) => "{$dir}/{$path}.php", [
            'windowing.libraries.gtk' => 'gtk',
            'ui-toolkits.libraries.gtk' => 'gtk',
        ]);
    }

    protected function mergeConfigs(): void
    {
        foreach ($this->configs() as $key => $path) {
            $this->mergeConfigFrom($path, $key);
        }
    }

    protected function publishConfigs(): void
    {
        $published = [];
        foreach ($this->configs() as $key => $path) {

            $published[$path] = $this->app->configPath("{$key}.php");
        }

        $this->publishes($published, 'surface-config');
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        $this->app->registerSingleton(GTKWindowBridge::class, fn(FrameworkCore $app) => new GTKWindowBridge($app));
        $this->app->alias(GTKWindowBridge::class, 'window-bridge:gtk');

        $this->app->registerSingleton(GTKToolkitBridge::class, fn(FrameworkCore $app) => new GTKToolkitBridge($app));
        $this->app->alias(GTKToolkitBridge::class, 'toolkit-bridge:gtk');
    }

    /**
     * Adds GTK's input driver to topside's manager, for the keys and mouse of GTK's windows, staged or
     * holding widgets.
     */
    protected function registerInput(): void
    {
        $this->callAfterResolving(
            InputManager::class,
            fn(InputManager $drivers) => $drivers->extend(
                'gtk',
                fn(FrameworkCore $app) => new GTKInput($app->make(GTKWindowBridge::class)),
            ),
        );
    }
}
