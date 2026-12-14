<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

function gtkEventsBridge(): GTKWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));

    return test()->bridge = new GTKWindowBridge($app);
}

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('returns false from commit() while the library is offline', function() {
    expect(gtkEventsBridge()->commit())->toBeFalse()
        ->and($this->bridge->commit(0.01))->toBeFalse();
});

it('returns true from commit() while the library is online', function() {
    $bridge = gtkEventsBridge();
    $bridge->bringOnline();

    expect($bridge->commit())->toBeTrue()
        ->and($bridge->commit(-1.0))->toBeTrue();
});

it('waits no longer than it is told to when nothing arrives', function() {
    $bridge = gtkEventsBridge();
    $bridge->bringOnline();
    $bridge->commit();

    $started = microtime(true);

    expect($bridge->commit(0.05))->toBeTrue()
        ->and(microtime(true) - $started)->toBeLessThan(1.0);
});

it('processes events with a window open and after it is closed', function() {
    $bridge = gtkEventsBridge();
    $bridge->bringOnline();
    $window = $bridge->window('main');
    $window->open();

    expect($bridge->commit())->toBeTrue()
        ->and($bridge->commit(0.05))->toBeTrue()
        ->and($window->status())->toBe(ProvisioningStatus::HYBRID);

    $window->close();

    expect($bridge->commit())->toBeTrue()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
});
