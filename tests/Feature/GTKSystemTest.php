<?php

use Psr\Log\NullLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Views\FilesDropped;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitAPI;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitBridge;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/*
 * What a window asks of the system: one real window in the whole file.
 */

/** The dialog the library shows for a request, unshown. */
function openDialogFor(GTKToolkitAPI $api, OpenRequest $request): GtkFileDialog
{
    return new ReflectionMethod($api, 'openDialog')->invoke($api, $request);
}

/** Hands a widget's drop target the files of a drop, as GDK does. */
function dropFiles(GtkDropTarget $target, array $paths, float $x, float $y): bool
{
    $gdk = FFI::cdef('
        typedef struct { size_t type; uint64_t data[2]; } GValue;
        size_t gdk_file_list_get_type(void);
        void *gdk_file_list_new_from_array(void **files, size_t count);
        GValue *g_value_init(GValue *value, size_t type);
        void g_value_take_boxed(GValue *value, void *boxed);
        void g_value_unset(GValue *value);
    ');
    $files = array_map(GFile::newForPath(...), $paths);
    $pointers = $gdk->new('void *['.count($files).']');
    foreach ($files as $index => $file) {
        $pointers[$index] = $gdk->cast('void *', $file->pointer());
    }
    $value = $gdk->new('GValue');
    $gdk->g_value_init(FFI::addr($value), $gdk->gdk_file_list_get_type());
    $gdk->g_value_take_boxed(FFI::addr($value), $gdk->gdk_file_list_new_from_array($pointers, count($files)));
    $taken = g_signal_emit_by_name($target, 'drop', $gdk->cast('intptr_t', FFI::addr($value))->cdata, $x, $y);
    $gdk->g_value_unset(FFI::addr($value));

    return $taken;
}

it('answers a window for the system it runs on', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', new NullLogger());
    $windows = new GTKWindowBridge($app);
    $windows->bringOnline();
    $toolkit = new GTKToolkitBridge($app);
    $api = $toolkit->api();

    try {
        $window = $windows->window('main');
        expect($window->open(new WindowOptions(title: 'System', width: 320, height: 240)))->toBeTrue();
        $kit = $toolkit->kit($window);
        $area = $kit->column('root')->column('area');

        // Light and dark, heard as they change.
        $heard = 0;
        $api->applyAppearance($window, Appearance::LIGHT);
        $api->watchAppearance($window, function () use (&$heard): void {
            $heard++;
        });
        expect($api->applyAppearance($window, Appearance::DARK))->toBeTrue()
            ->and($api->shownAppearance($window))->toBe(Appearance::DARK)
            ->and($heard)->toBe(1);
        $api->watchAppearance($window, null);
        $api->applyAppearance($window, Appearance::LIGHT);
        expect($api->shownAppearance($window))->toBe(Appearance::LIGHT)
            ->and($heard)->toBe(1)
            ->and($api->applyAppearance($window, Appearance::SYSTEM))->toBeTrue();

        expect($api->bringForward($window))->toBeTrue();

        // An alert is shown over the window, and one nobody answered is dismissed with it.
        $api->showAlertDialog($window, new Alert('Discard?', 'It is not saved.', ['Cancel', 'Discard'], 0, 0), function (): void {});

        // What the open dialog can be asked for, and what it is made with.
        expect($api->canOpen(new OpenRequest()))->toBeTrue()
            ->and($api->canOpen(new OpenRequest(several: true)))->toBeTrue()
            ->and($api->canOpen(new OpenRequest(choose: OpenKind::FOLDERS)))->toBeTrue()
            ->and($api->canOpen(new OpenRequest(choose: OpenKind::FOLDERS, several: true)))->toBeFalse()
            ->and($api->canOpen(new OpenRequest(choose: OpenKind::EITHER)))->toBeFalse();
        $dialog = openDialogFor($api, new OpenRequest(title: 'Open', folder: '/tmp', extensions: ['json', 'csv']));
        expect(g_object_get_property($dialog, 'title'))->toBe('Open')
            ->and(g_object_get_property($dialog, 'initial-folder')->getPath())->toBe('/tmp')
            ->and($dialog->getFilters()->getItem(0)->getName())->toBe('*.json, *.csv')
            ->and(openDialogFor($api, new OpenRequest())->getFilters())->toBeNull();

        // What cannot go to the trash says why.
        expect($api->trash()->available())->toBeTrue()
            ->and($api->trash()->put(sys_get_temp_dir().'/no-such-file-'.uniqid()))->toBeString();

        // The fields asked for, in the order the locale has them.
        expect($api->datePattern('yMd'))->toMatch('/y/')->toMatch('/M/')->toMatch('/d/')
            ->and($api->datePattern('jm'))->toMatch('/[hH].*mm/');

        // A clipboard is the person's: written where the test has a display of its own.
        if (PHP_OS_FAMILY === 'Linux') {
            expect($api->clipboard()->writeText('größer 1'))->toBeTrue()
                ->and($api->clipboard()->readText())->toBe('größer 1');
        }

        // Files reach the primitive that accepts them, until it does no more.
        $area->acceptFiles();
        $targets = new ReflectionProperty($api, 'fileDrops')->getValue($api);
        $target = new ReflectionProperty($targets, 'targets')->getValue($targets)[$area];
        $kit->mailbox()->drain();
        expect($target->getWidget())->toBe($area->native())
            ->and(g_signal_emit_by_name($target, 'enter', 4.0, 5.0))->toBe(GDK_ACTION_COPY)
            ->and(g_signal_emit_by_name($target, 'motion', 6.0, 7.0))->toBe(GDK_ACTION_COPY);

        if (extension_loaded('ffi')) {
            expect(dropFiles($target, ['/tmp/left', '/tmp/right side'], 8.0, 9.0))->toBeTrue();
            $dropped = array_values(array_filter($kit->mailbox()->drain(), fn (object $mail): bool => $mail instanceof FilesDropped));
            expect($dropped)->toHaveCount(1)
                ->and($dropped[0]->paths)->toBe(['/tmp/left', '/tmp/right side']);
        }

        $area->acceptFiles(false);
        expect($target->getWidget())->toBeNull();
    } finally {
        $windows->takeOffline();
    }
});
