<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/**
 * Whether the Dock icon can be read back: only on a Mac with the appkit extension loaded.
 */
function dockIconReadable(): bool
{
    return (PHP_OS_FAMILY == 'Darwin') && extension_loaded('appkit');
}

function dockIconRemoved(): bool
{
    return NSApplication::sharedApplication()->activationPolicy() == NSApplicationActivationPolicy::PROHIBITED;
}

/**
 * An application holding only config and a logger that keeps what it is given.
 */
function gtkApp(array $config = []): RenderedInstance
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository($config));
    $app->registerInstance('log', new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
        }
    });

    return $app;
}

function gtkBridge(): GTKWindowBridge
{
    return new GTKWindowBridge(gtkApp());
}

afterEach(function () {
    gtkBridge()->takeOffline();
});

it('brings the gtk library online with bringOnline()', function() {
    $bridge = gtkBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and(gtk_is_initialized())->toBeTrue();
});

it('calls bringOnline() and takes the gtk library offline when takeOffline() is called because no windows were open. ', function() {
    $bridge = gtkBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue();

    if(dockIconReadable())
    {
        expect(dockIconRemoved())->toBeTrue();
    }
});

it('returns true when calling bringOnline() when calling it a second time after the first bringOnline() returns true.', function() {
    $bridge = gtkBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->bringOnline())->toBeTrue();
});

it('returns true when calling takeOffline() when calling it a second time after the first takeOffline() returns true.', function() {
    $bridge = gtkBridge();
    $bridge->bringOnline();

    expect($bridge->takeOffline())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue();

    if(dockIconReadable())
    {
        expect(dockIconRemoved())->toBeTrue();
    }
});

it('returns true when going online, coming offline then back online.', function() {
    $bridge = gtkBridge();

    expect($bridge->bringOnline())->toBeTrue()
        ->and($bridge->takeOffline())->toBeTrue()
        ->and($bridge->bringOnline())->toBeTrue();
});

it('answers online from a second bridge once the first brought the library online', function() {
    $first = gtkBridge();
    $second = gtkBridge();
    $first->bringOnline();

    expect($second->bringOnline())->toBeTrue()
        ->and($second->takeOffline())->toBeTrue()
        ->and($first->takeOffline())->toBeTrue();
});
