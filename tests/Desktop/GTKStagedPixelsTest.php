<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowingAPI;

/*
 * One real window in the whole file, staged by its one test, which asserts everything on it.
 */

beforeEach(function () {
    $this->buffers = [];
});

/**
 * A painter's frame: memory of one colour held by ext-posi, at a pitch wider than its rows, and the
 * rectangles it repainted.
 */
function gtkStagedPainted(SurfaceGeometry $geometry): PaintsMemory
{
    $pitch = ($geometry->width + 8) * 4;
    $address = posi_mem_alloc($pitch * $geometry->height);
    posi_mem_write($address, str_repeat("\x40\x80\xC0\xFF", intdiv($pitch * $geometry->height, 4)), 0);
    test()->buffers = [...test()->buffers, $address];

    return new class ($address, $pitch, $geometry) implements PaintsMemory {
        /** @var list<Rect> */
        public array $changed = [];

        public function __construct(private int $address, private int $pitch, private SurfaceGeometry $geometry) {}

        public function memory(): ?PixelMemory
        {
            return new PixelMemory($this->address, $this->pitch);
        }

        public function geometry(): ?SurfaceGeometry
        {
            return $this->geometry;
        }

        public function formats(): array
        {
            return [PixelFormat::ARGB8888];
        }

        public function repainted(): array
        {
            return $this->changed;
        }
    };
}

it('stages a window for a pixel surface on a picture, shows the frames it is handed there, follows a resize, and turns a close request and, on macOS, Quit into its close request', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['app' => ['name' => 'Staged Pixels']]));
    $log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app->registerInstance('log', $log);

    $bridge = new GTKWindowBridge($app);
    $bridge->bringOnline();
    $mac = PHP_OS_FAMILY === 'Darwin';

    try {
        $surface = new PixelSurface();
        $window = $bridge->window('main');
        $closeRequests = 0;
        $window->onCloseRequested(function () use (&$closeRequests): void {
            $closeRequests++;
        });

        expect($window->queueSurface($surface)->stage(new WindowOptions(title: 'GTK stage', width: 480, height: 360))->status())
            ->toBe(ProvisioningStatus::STAGED, implode(' ', $log->records));

        $picture = $window->picture();
        $native = $picture?->getNative();

        expect($picture)->toBeInstanceOf(GtkPicture::class)
            ->and($native)->toBeInstanceOf(GtkWindow::class)
            ->and($native->getChild()?->pointer())->toBe($picture->pointer())
            ->and($surface->host())->toBe($window);

        // GTK lays the picture out a few turns after the window is shown; until then it measures 0.
        for ($turn = 0; $turn < 80 && !$window->drawable(); $turn++) {
            $bridge->commit(0.05);
        }

        $scale = $native->getSurface()->getScale();

        expect($window->drawable())->toBeTrue(implode(' ', $log->records))
            ->and($surface->status())->toBe(AttachmentStatus::ATTACHED)
            ->and($surface->geometry()->format)->toBe(PixelFormat::ARGB8888)
            ->and($surface->geometry()->scale)->toBe($scale)
            ->and([$surface->geometry()->width, $surface->geometry()->height])->toBe([(int) round($picture->getWidth() * $scale), (int) round($picture->getHeight() * $scale)])
            ->and($surface->geometry()->width)->toBe((int) round(480 * $scale))
            ->and($surface->backing()->memory)->toBeNull()
            ->and($surface->backing()->handle)->not->toBeNull();

        // A whole frame is a texture the size of the surface. A frame that repainted one rectangle is a
        // new texture of the same size, built over the first on GTK 4.16 and newer.
        $frame = gtkStagedPainted($surface->geometry());

        expect($surface->present($frame))->toBeTrue(implode(' ', $log->records));
        $first = $picture->getPaintable();

        expect($first)->toBeInstanceOf(GdkTexture::class)
            ->and([$first->getWidth(), $first->getHeight()])->toBe([$surface->geometry()->width, $surface->geometry()->height]);

        $frame->changed = [new Rect(8.5, 8.5, 32.0, 16.0)];
        expect($surface->present($frame))->toBeTrue(implode(' ', $log->records));
        $second = $picture->getPaintable();

        expect($second)->toBeInstanceOf(GdkTexture::class)
            ->and($second->pointer())->not->toBe($first->pointer())
            ->and([$second->getWidth(), $second->getHeight()])->toBe([$surface->geometry()->width, $surface->geometry()->height]);

        // The title can be changed once the window is staged.
        $window->setTitle('GTK stage, retitled');
        expect($native->getTitle())->toBe('GTK stage, retitled');

        // The window grows: the surface is reshaped the turn the picture is, a frame painted at the old
        // size is refused, and one at the new size is shown at the new size. Which way a window grows is
        // the window system's to say, so the picture's own size is the measure.
        $before = $surface->generation();
        $was = [$picture->getWidth(), $picture->getHeight()];
        $native->setDefaultSize(640, 480);

        for ($turn = 0; $turn < 80 && [$picture->getWidth(), $picture->getHeight()] == $was; $turn++) {
            $bridge->commit(0.05);
        }

        $bridge->commit(0.05);
        $scale = $native->getSurface()->getScale();

        expect($surface->generation())->toBeGreaterThan($before)
            ->and([$picture->getWidth(), $picture->getHeight()])->not->toBe($was)
            ->and([$surface->geometry()->width, $surface->geometry()->height])->toBe([(int) round($picture->getWidth() * $scale), (int) round($picture->getHeight() * $scale)])
            ->and($surface->present($frame))->toBeFalse()
            ->and($picture->getPaintable()->pointer())->toBe($second->pointer());

        $grown = gtkStagedPainted($surface->geometry());

        expect($surface->present($grown))->toBeTrue(implode(' ', $log->records))
            ->and([$picture->getPaintable()->getWidth(), $picture->getPaintable()->getHeight()])->toBe([$surface->geometry()->width, $surface->geometry()->height]);

        // Closing the window from the window system raises the window's close request.
        $native->close();
        $bridge->commit(0.05);

        expect($closeRequests)->toBe(1)
            ->and($window->status())->toBe(ProvisioningStatus::STAGED);

        // On macOS the application has an app.quit action, which GTK runs for Cmd+Q, the application
        // menu's Quit and the Dock's Quit, and it raises the close request too.
        $application = GTKWindowingAPI::application();

        if ($mac) {
            expect($application?->hasAction('quit'))->toBeTrue();

            $application->activateAction('quit', null);

            expect($closeRequests)->toBe(2);
        }

        // Closing detaches the surface, which stays queued for the next stage, and takes the frame off
        // the picture.
        $window->close();

        expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED)
            ->and($window->picture())->toBeNull()
            ->and($picture->getPaintable())->toBeNull()
            ->and($surface->status())->toBe(AttachmentStatus::DETACHED)
            ->and($window->drawingSurface())->toBe($surface);

        // Going offline takes back the app.quit action the stage gave.
        expect($bridge->takeOffline())->toBeTrue();

        if ($mac) {
            expect($application->hasAction('quit'))->toBeFalse();
        }

        expect(implode(' ', $log->records))->not->toContain('showed no frame');
    } finally {
        $bridge->window('main')->close();
        $bridge->takeOffline();

        foreach ($this->buffers as $address) {
            posi_mem_free($address);
        }
    }
});
