<?php

use Psr\Log\AbstractLogger;
use Surface\Input\Input;
use Surface\Input\InputManager;
use Voyager\Config\Repository;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\Core\RenderedInstance;
use Voyager\IOPools\ResourceRegistry;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\Mail\KeyPressed;
use Surface\Contracts\Input\Mail\KeyReleased;
use Surface\Contracts\Input\Mail\TextEntered;
use Surface\Contracts\Input\Mail\PointerMoved;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\Mail\PointerPressed;
use Surface\Contracts\Input\Mail\PointerScrolled;
use Surface\Contracts\Input\Mail\PointerReleased;
use Surface\Contracts\Windowing\WindowOptions;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\GTK\Input\GTKInput;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/*
 * One real window in the whole file: the first test stages it and asserts everything on it. The other
 * test opens none. A click's button is GTK's current button, which only a real press has; the probe
 * runs on the machines check clicks with real input.
 */

/**
 * A bridge over an application with config, a logger that keeps what it is given, an event loop that
 * keeps what is posted to it, and topside's input manager holding GTK's driver.
 */
function inputGTKBridge(array $input = []): GTKWindowBridge
{
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['input' => $input]));
    $app->registerInstance('log', test()->log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    });

    $registry = new ResourceRegistry();
    $app->registerInstance('event-loop', test()->loop = new EventLoop(
        $registry,
        new LoopWaiter($registry, new StreamSelectWaiterBackend(), 5_000_000),
        new GuzzlePromiseEngine(),
    ));

    test()->posted = [];
    $bridge = test()->bridge = new GTKWindowBridge($app);
    $bridge->bringOnline();
    Input::make($app);
    $app->registerSingleton(InputManager::class, fn () => new InputManager($app));
    $app->make(InputManager::class)->extend('gtk', fn () => test()->driver = new GTKInput($bridge));

    return $bridge;
}

/**
 * @return list<object>
 */
function gtkMail(string $class): array
{
    test()->posted = [...test()->posted, ...test()->loop->registry->mail()];

    return array_values(array_filter(test()->posted, fn (object $mail): bool => $mail instanceof $class));
}

afterEach(function () {
    Input::close();
    $this->bridge->window('main')->close();
    $this->bridge->takeOffline();
});

it('reads the keys, composed text and pointer of a staged GTK window through its controllers', function () {
    $bridge = inputGTKBridge();
    $window = $bridge->window('main')->queueSurface(new PixelSurface())->stage(new WindowOptions(width: 320, height: 240));

    for($turn = 0; $turn < 10; $turn++)
    {
        $bridge->commit(0.01);
    }

    expect($window->status())->toBe(ProvisioningStatus::STAGED, implode(' ', $this->log->records))
        ->and(Input::watch($window))->toBeTrue()
        ->and(Input::textEntry('main', true))->toBeTrue();

    $watched = (fn () => $this->watched)->call(test()->driver)[spl_object_id($window)];
    [$keys] = $watched['keys'];
    [$motion, $scroll, $left] = $watched['mouse'];

    // GTK's keycode is the platform's: the A key's is 0 on macOS and 38 on X11 and Wayland.
    $a = (PHP_OS_FAMILY == 'Darwin') ? 0 : 38;
    g_signal_emit_by_name($keys, 'key-pressed', 0x41, $a, GDK_SHIFT_MASK);

    // On Linux an input method context composes the text; on macOS the press's own keyval is the text.
    if($watched['im'])
    {
        g_signal_emit_by_name($watched['im'], 'commit', 'A');
    }

    g_signal_emit_by_name($keys, 'key-released', 0x61, $a, 0);
    // GTK's null key on macOS, VoidSymbol with keycode 0, is no key.
    g_signal_emit_by_name($keys, 'key-pressed', 0xffffff, 0, 0);

    expect(gtkMail(KeyPressed::class))->toEqual([new KeyPressed('main', Key::KEY_A, new Modifiers(shift: true), false)])
        ->and(gtkMail(TextEntered::class))->toEqual([new TextEntered('main', 'A')])
        ->and(gtkMail(KeyReleased::class))->toEqual([new KeyReleased('main', Key::KEY_A, new Modifiers())]);

    // Positions are the picture's, the content; GTK's dy is down, topside's up.
    g_signal_emit_by_name($motion, 'motion', 40.5, 20.0);
    g_signal_emit_by_name($scroll, 'scroll', 0.0, 1.0);

    expect(gtkMail(PointerMoved::class))->toEqual([new PointerMoved('main', 40.5, 20.0, 0.0, 0.0)])
        ->and(gtkMail(PointerScrolled::class))->toEqual([new PointerScrolled('main', 0.0, -1.0, false)]);

    // The left button's own gesture; a cancelled one, claimed by a widget, lets its button go.
    g_signal_emit_by_name($left, 'pressed', 1, 40.5, 20.0);
    expect(Input::pointer('main')->held(PointerButton::LEFT))->toBeTrue();

    g_signal_emit_by_name($left, 'cancel', null);
    expect(Input::pointer('main')->held(PointerButton::LEFT))->toBeFalse()
        ->and(gtkMail(PointerPressed::class))->toEqual([new PointerPressed('main', PointerButton::LEFT, 40.5, 20.0)])
        ->and(gtkMail(PointerReleased::class))->toEqual([new PointerReleased('main', PointerButton::LEFT, 40.5, 20.0)]);

    expect(Input::textEntry('main', false))->toBeTrue()
        ->and((fn () => $this->watched)->call(test()->driver)[spl_object_id($window)]['im'])->toBeNull()
        ->and((fn () => $this->watched)->call(test()->driver)[spl_object_id($window)]['text'])->toBeFalse();

    $window->close();

    expect(Input::keyboard('main'))->toBeNull()
        ->and((fn () => $this->watched)->call(test()->driver))->toBe([]);
});

it('refuses to watch the machine\'s keys, which GTK reports only for its own windows', function () {
    inputGTKBridge(['keyboard' => ['default' => 'gtk']]);

    expect(Input::watchMachine())->toBeFalse()
        ->and($this->log->records)->toContain("GTK did not watch the machine's keys: GTK reports them only for its own windows.");
});
