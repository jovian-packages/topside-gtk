<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\ShaderSurface;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Painting\PaintsMemory;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Mail\Views\CanvasResized;
use Surface\Contracts\Toolkits\Mail\Views\CanvasAttached;
use Surface\Contracts\Drawing\StateMachines\AttachmentStatus;
use Jovian\UIToolkits\GTK\UI\GTKCanvas;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitBridge;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/*
 * ONE real window in the whole file: this test opens it and asserts everything on it.
 */

/**
 * Pixels painted at $geometry, as a painter that paints into memory answers for them: one colour in
 * every pixel, in memory ext-posi allocates for the test. $changed is what the last frame repainted.
 */
function paintedFrame(SurfaceGeometry $geometry): PaintsMemory
{
    $pitch = $geometry->width * 4;
    $address = posi_mem_alloc($pitch * $geometry->height);
    posi_mem_write($address, str_repeat("\x40\x80\xC0\xFF", $geometry->width * $geometry->height));

    return new class ($address, $pitch, $geometry) implements PaintsMemory {
        /** @var list<Rect> */
        public array $changed = [];

        public function __construct(public readonly int $address, private readonly int $pitch, private readonly SurfaceGeometry $geometry) {}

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

it('hosts a pixel surface on a picture and shows the pixels it is handed there, an opengl surface on a GL area and, where a view can be laid over a widget, a shader surface on that view', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app->registerInstance('log', $log);

    $windowBridge = new GTKWindowBridge($app);
    $windowBridge->bringOnline();
    $toolkitBridge = new GTKToolkitBridge($app);
    $laysAView = (PHP_OS_FAMILY === 'Darwin') && extension_loaded('appkit');
    $frames = [];

    try {
        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'GTK canvas', width: 480, height: 420)))->toBeTrue();

        $kit = $toolkitBridge->kit($window);
        $root = $kit->column('root');
        $fill = Style::empty()->withFill(Fill::BOTH);

        // A pixel surface on the widget GTK shows a texture in.
        $pixel = new PixelSurface();
        /** @var GTKCanvas $picture */
        $picture = $root->canvas('picture', $pixel);
        $picture->setStyle($fill);

        // A shader surface naming opengl on a GL area, whose context is GTK's own.
        $opengl = new ShaderSurface('opengl');
        /** @var GTKCanvas $area */
        $area = $root->canvas('area', $opengl);
        $area->setStyle($fill);

        // A shader surface naming no graphics API, last in the column so its foot is the window's.
        $shader = new ShaderSurface();
        /** @var GTKCanvas $canvas */
        $canvas = $root->canvas('stage', $shader);
        $canvas->setStyle($fill);

        expect($picture)->toBeInstanceOf(GTKCanvas::class)
            ->and($picture->native())->toBeInstanceOf(GtkPicture::class)
            ->and($pixel->host())->toBe($picture)
            ->and($pixel->status())->toBe(AttachmentStatus::DETACHED)
            ->and($area->native())->toBeInstanceOf(GtkGLArea::class)
            ->and($opengl->host())->toBe($area);

        $mail = [];
        for ($turn = 0; $turn < 80 && !($picture->drawable() && $area->drawable() && (!$laysAView || $canvas->drawable())); $turn++) {
            $windowBridge->commit(0.05);
            array_push($mail, ...$toolkitBridge->mailbox()->drain());
        }

        $scale = $window->nativeWindow()->getSurface()->getScale();
        $attached = array_map(
            static fn (CanvasAttached $m): string => $m->path,
            array_values(array_filter($mail, static fn (object $m): bool => $m instanceof CanvasAttached)),
        );

        expect($picture->drawable())->toBeTrue(implode(' ', $log->records))
            ->and($pixel->status())->toBe(AttachmentStatus::ATTACHED)
            ->and($pixel->geometry()->scale)->toBe($scale)
            ->and([$pixel->geometry()->width, $pixel->geometry()->height])->toBe([(int) round($picture->native()->getWidth() * $scale), (int) round($picture->native()->getHeight() * $scale)])
            ->and($pixel->geometry()->width)->toBe((int) round(480 * $scale))
            ->and($pixel->geometry()->format)->toBe(PixelFormat::ARGB8888)
            ->and($pixel->backing()->handle)->toBeNull()
            ->and($pixel->backing()->memory)->toBeNull()
            ->and($attached)->toContain('root.picture', 'root.area');

        expect($area->drawable())->toBeTrue(implode(' ', $log->records))
            ->and([$opengl->geometry()->width, $opengl->geometry()->height])->toBe([(int) round($area->native()->getWidth() * $scale), (int) round($area->native()->getHeight() * $scale)])
            ->and($opengl->backing()->handle)->toBeNull()
            ->and($opengl->backing()->memory)->toBeNull();

        if ($laysAView) {
            // The view is a child of the content view of the NSWindow GDK made, at the widget's place.
            $overlay = $canvas->overlay();
            $content = NSWindow::fromPointer($window->nativeWindow()->getSurface()->getNativeWindow())->contentView();
            $frame = $overlay->frame();
            $foot = $content->isFlipped() ? $content->bounds()->height - ($frame->y + $frame->height) : $frame->y;

            expect($canvas->drawable())->toBeTrue(implode(' ', $log->records))
                ->and($shader->status())->toBe(AttachmentStatus::ATTACHED)
                ->and($shader->backing()->handle->kind)->toBe(NativeHandleKind::COCOA_LAYER)
                ->and($shader->backing()->handle->address)->toBe($overlay->layer()->pointer())
                ->and($shader->backing()->handle->address)->not->toBe(0)
                ->and($shader->backing()->memory)->toBeNull()
                ->and($overlay->superview()->pointer())->toBe($content->pointer())
                ->and([$shader->geometry()->width, $shader->geometry()->height])->toBe([(int) round($canvas->native()->getWidth() * $scale), (int) round($canvas->native()->getHeight() * $scale)])
                ->and([(int) round($frame->width), (int) round($frame->height)])->toBe([$canvas->native()->getWidth(), $canvas->native()->getHeight()])
                ->and((int) round($frame->x))->toBe(0)
                ->and((int) round($foot))->toBe(0)
                ->and($attached)->toContain('root.stage');
        } else {
            expect($canvas->drawingSurface())->toBeNull()
                ->and($shader->host())->toBeNull()
                ->and($canvas->overlay())->toBeNull()
                ->and(implode(' ', $log->records))->toContain('Canvas [root.stage] did not take its surface: GTK makes no child window to give a handle from on this system.');
        }

        // Painted pixels are shown as a texture on the picture, the size of the surface. A frame that
        // repainted one rectangle is a new texture of the same size, built over the first on GTK 4.16
        // and newer, with the rectangle widened to the pixels it touches.
        $frames[] = $frame = paintedFrame($pixel->geometry());

        expect($pixel->present($frame))->toBeTrue(implode(' ', $log->records));
        $first = $picture->native()->getPaintable();

        expect($first)->toBeInstanceOf(GdkTexture::class)
            ->and([$first->getWidth(), $first->getHeight()])->toBe([$pixel->geometry()->width, $pixel->geometry()->height]);

        $frame->changed = [new Rect(8.5, 8.5, 32.0, 16.0)];
        expect($pixel->present($frame))->toBeTrue(implode(' ', $log->records));
        $second = $picture->native()->getPaintable();

        expect($second)->toBeInstanceOf(GdkTexture::class)
            ->and($second->pointer())->not->toBe($first->pointer())
            ->and([$second->getWidth(), $second->getHeight()])->toBe([$pixel->geometry()->width, $pixel->geometry()->height]);

        // The window grows: each surface is reshaped the turn its widget is, and each canvas says so.
        // Which way it grows is the window system's to say: under one Wayland compositor a mapped GTK
        // window given a new default size grew in height alone. So the widget's own size is the measure.
        $before = $pixel->generation();
        $was = [$picture->native()->getWidth(), $picture->native()->getHeight()];
        $window->nativeWindow()->setDefaultSize(640, 520);

        $mail = [];
        for ($turn = 0; $turn < 80 && [$picture->native()->getWidth(), $picture->native()->getHeight()] == $was; $turn++) {
            $windowBridge->commit(0.05);
            array_push($mail, ...$toolkitBridge->mailbox()->drain());
        }

        // GDK can report another scale once the window has settled on its display, which reshapes too.
        $windowBridge->commit(0.05);
        array_push($mail, ...$toolkitBridge->mailbox()->drain());
        $scale = $window->nativeWindow()->getSurface()->getScale();

        $resized = array_values(array_filter($mail, static fn (object $m): bool => ($m instanceof CanvasResized) && ($m->uuid == $picture->uuid())));

        expect($pixel->generation())->toBeGreaterThan($before)
            ->and([$picture->native()->getWidth(), $picture->native()->getHeight()])->not->toBe($was)
            ->and([$pixel->geometry()->width, $pixel->geometry()->height])->toBe([(int) round($picture->native()->getWidth() * $scale), (int) round($picture->native()->getHeight() * $scale)])
            ->and($resized)->not->toBeEmpty()
            ->and([end($resized)->width, end($resized)->height])->toBe([$pixel->geometry()->width, $pixel->geometry()->height]);

        // A frame painted at the new size is shown at the new size; one painted at the old size is not.
        expect($pixel->present($frame))->toBeFalse()
            ->and($picture->native()->getPaintable()->pointer())->toBe($second->pointer());

        $frames[] = $grown = paintedFrame($pixel->geometry());
        $grown->changed = [new Rect(0.0, 0.0, 16.0, 16.0)];

        expect($pixel->present($grown))->toBeTrue(implode(' ', $log->records))
            ->and([$picture->native()->getPaintable()->getWidth(), $picture->native()->getPaintable()->getHeight()])->toBe([$pixel->geometry()->width, $pixel->geometry()->height]);

        if ($laysAView) {
            $overlay = $canvas->overlay();
            $frame = $overlay->frame();
            $foot = $content->isFlipped() ? $content->bounds()->height - ($frame->y + $frame->height) : $frame->y;

            expect([$shader->geometry()->width, $shader->geometry()->height])->toBe([(int) round($canvas->native()->getWidth() * $scale), (int) round($canvas->native()->getHeight() * $scale)])
                ->and([(int) round($frame->width), (int) round($frame->height)])->toBe([$canvas->native()->getWidth(), $canvas->native()->getHeight()])
                ->and((int) round($foot))->toBe(0)
                ->and($shader->backing()->handle->address)->toBe($overlay->layer()->pointer());
        }

        // A graphics API GTK has no widget for: the canvas is built with nothing to host.
        $named = new ShaderSurface('vulkan');
        $refused = $root->canvas('refused', $named);

        expect($refused->drawingSurface())->toBeNull()
            ->and($named->host())->toBeNull()
            ->and(implode(' ', $log->records))->toContain('Canvas [root.refused] did not take its surface: GTK has no widget for [vulkan].');

        // Removing the canvas lets its surface go, and takes its view out of the window.
        if ($laysAView) {
            $overlay = $canvas->overlay();
            $canvas->remove();

            expect($shader->status())->toBe(AttachmentStatus::DETACHED)
                ->and($shader->host())->toBeNull()
                ->and($canvas->overlay())->toBeNull()
                ->and($overlay->superview())->toBeNull();
        }

        // Closing the window removes what is in it, so the other surfaces are let go as well, and the
        // picture shows nothing.
        $window->close();

        expect($picture->isRemoved())->toBeTrue()
            ->and($picture->native()->getPaintable())->toBeNull()
            ->and($pixel->status())->toBe(AttachmentStatus::DETACHED)
            ->and($pixel->host())->toBeNull()
            ->and($opengl->host())->toBeNull();
    } finally {
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();

        foreach ($frames as $painted) {
            posi_mem_free($painted->address);
        }
    }
});
