<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\GTK\Windowing\GTKWindow;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/*
 * One real window in the whole file: the first test stages it and asserts everything on it. The other
 * tests are refusals, which open none.
 */

/**
 * An online bridge over an application holding only config and a logger that keeps what it is given.
 */
function surfaceGtkBridge(): GTKWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', test()->log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    });

    $bridge = new GTKWindowBridge($app);
    $bridge->bringOnline();

    return test()->bridge = $bridge;
}

/**
 * Commits the bridge until the window's surface is at least $width pixels wide: until the window is
 * mapped, a few turns after it is shown, GDK reports a size of 0 on macOS and of 1 x 1 on X11.
 */
function gtkCommitUntilMapped(GTKWindowBridge $bridge, GTKWindow $window, int $width): int
{
    $turns = 0;

    do
    {
        $bridge->commit(0.05);
        $turns++;
    }
    while((($window->drawingSurface()->geometry()?->width ?? 0) < $width) && ($turns < 60));

    return $turns;
}

/**
 * The kind of handle the backend GDK is running on gives.
 */
function gtkHandleKind(): NativeHandleKind
{
    $display = GdkDisplay::getDefault();

    return match(true) {
        PHP_OS_FAMILY === 'Darwin' => NativeHandleKind::COCOA_WINDOW,
        $display instanceof GdkWaylandDisplay => NativeHandleKind::WAYLAND_SURFACE,
        default => NativeHandleKind::X11_WINDOW,
    };
}

afterEach(function () {
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('gives a surface the native handle of the window\'s GdkSurface, its size once mapped, and detaches it at close()', function() {
    $bridge = surfaceGtkBridge();
    $surface = new ShaderSurface();
    $window = $bridge->window('main')->queueSurface($surface)->stage(new WindowOptions(width: 320, height: 240));

    expect($window->status())->toBe(ProvisioningStatus::STAGED, implode(' ', $this->log->records))
        ->and($surface->status())->toBe(AttachmentStatus::ATTACHED);

    gtkCommitUntilMapped($bridge, $window, 320);

    $gdk = (fn() => $this->window)->call($window)->getSurface();
    $geometry = $surface->geometry();
    $handle = $surface->backing()->handle;

    expect($window->drawable())->toBeTrue()
        ->and($surface->host())->toBe($window)
        ->and($geometry->scale)->toBe($gdk->getScale())
        ->and([$geometry->width, $geometry->height])->toBe([(int) round($gdk->getWidth() * $geometry->scale), (int) round($gdk->getHeight() * $geometry->scale)])
        ->and($geometry->width)->toBeGreaterThanOrEqual((int) round(320 * $geometry->scale))
        ->and($geometry->height)->toBeGreaterThanOrEqual((int) round(240 * $geometry->scale))
        ->and($geometry->format)->toBeNull()
        ->and($handle->kind)->toBe(gtkHandleKind())
        ->and($handle->address)->not->toBe(0)
        ->and($handle->display != 0)->toBe($handle->kind != NativeHandleKind::COCOA_WINDOW)
        ->and($surface->backing()->memory)->toBeNull();

    $attached = $surface->generation();
    $window->close();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($surface->generation())->toBeGreaterThan($attached)
        ->and($window->drawingSurface())->toBe($surface)
        ->and((fn() => $this->window)->call($window))->toBeNull();
});

it('refuses a named graphics API, having no creation switch for one, before making a window', function() {
    $bridge = surfaceGtkBridge();
    $surface = new ShaderSurface('vulkan');
    $window = $bridge->window('main')->queueSurface($surface)->stage();

    expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and((fn() => $this->window)->call($window))->toBeNull()
        ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and(implode(' ', $this->log->records))->toContain('GTK has no creation switch for [vulkan]');
});

it('refuses to open a window while a surface is queued for a stage, before making one', function() {
    $bridge = surfaceGtkBridge();
    $surface = new PixelSurface();
    $window = $bridge->window('main')->queueSurface($surface);

    expect($window->open())->toBeFalse()
        ->and((fn() => $this->window)->call($window))->toBeNull()
        ->and($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
        ->and($window->drawingSurface())->toBe($surface)
        ->and(implode(' ', $this->log->records))->toContain('a surface is queued for a stage');
});
