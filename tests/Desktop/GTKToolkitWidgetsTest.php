<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\NutsAndBolts\Color;
use Surface\Contracts\Toolkits\UI\Alignment;
use Surface\Contracts\Toolkits\UI\CollectionItem;
use Surface\Contracts\Toolkits\UI\Corners;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Contracts\Toolkits\UI\OptionIcon;
use Surface\Contracts\Toolkits\UI\Size;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TableColumn;
use Surface\Contracts\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\TKWebView;
use Surface\Contracts\Toolkits\UI\TreeNode;
use Surface\Contracts\Toolkits\Mail\Views\RowSelected;
use Surface\Contracts\Toolkits\Mail\Views\TextSubmitted;
use Surface\Contracts\Toolkits\Mail\Views\SplitMoved;
use Surface\Contracts\Toolkits\Mail\Views\NodeSelected;
use Surface\Contracts\Toolkits\Mail\Views\ItemActivated;
use Surface\Contracts\Toolkits\Mail\Views\DateChanged;
use Surface\Contracts\Toolkits\Mail\Views\SelectionChanged;
use Surface\Contracts\Toolkits\Mail\Views\TabSelected;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;
use Surface\Contracts\Toolkits\Mail\Views\Toggled;
use Surface\Contracts\Toolkits\Mail\Views\AudioEnded;
use Surface\Contracts\Toolkits\Mail\Views\AudioPlaying;
use Surface\Contracts\Toolkits\Mail\Views\VideoEnded;
use Surface\Contracts\Toolkits\Mail\Views\VideoFailed;
use Surface\Contracts\Toolkits\Mail\Views\VideoPaused;
use Surface\Contracts\Toolkits\Mail\Views\VideoPlaying;
use Surface\Contracts\Toolkits\Mail\Views\ValueChanged;
use Surface\Contracts\Toolkits\Mail\Views\TextChanged;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitBridge;
use Jovian\UIToolkits\GTK\UI\GTKTable;
use Jovian\UIToolkits\GTK\UI\GTKVideo;
use Jovian\UIToolkits\GTK\UI\GTKPlayerVideo;
use Surface\Media\MediaPlayerManager;
use Jovian\UIToolkits\GTK\Tests\Fixtures\ClipPlayer;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/*
 * Gate G3 & G4 for GTK: one real window in the whole file.
 */

it('builds every registered GTK primitive, reads values back natively, raises mail, and reports window notices (G3 + G4)', function () {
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

    try {
        expect($toolkitBridge->primitiveFor(TKWebView::class))->toBeNull();

        $window = $windowBridge->window('main');
        expect($window->open(new WindowOptions(title: 'G3/G4 GTK', width: 520, height: 420)))->toBeTrue();

        $kit = $toolkitBridge->kit($window)->confirmClose();
        // The widgets scroll inside the window, so the window can take any size the test asks for.
        $root = $kit->column('root', spacing: 6, padding: 8)->scrollView('scroller')->column('body', 6);

        $label = $root->label('lbl', 'Hello GTK');
        $label->setStyle(
            Style::empty()
                ->withMinSize(new Size(120, 24))
                ->withBackground(Color::hex('#223344'))
                ->withCornerRadius(Corners::parse(8)),
        );
        expect($label->native()->getText())->toBe('Hello GTK');

        $btn = $root->button('btn', 'Tap');
        $input = $root->textInput('inp', 'abc', 'hint');
        $input->setValue('updated');

        $area = $root->textArea('area', 'body');
        $area->setValue('body2');

        $cb = $root->checkbox('cb', 'Accept', true);
        $toggle = $root->toggle('tog', true);
        $tbtn = $root->toggleButton('tbtn', 'Pin', true);
        $seg = $root->segmentedControl('seg', ['A', 'B', 'C'], 1);

        $dd = $root->dropdown('dd', ['One', 'Two'], 0);
        $dd->setSelected(1);
        expect($dd->native()->getSelected())->toBe(1);

        $combo = $root->comboBox('combo', 'val', ['val', 'other']);
        $dp = $root->datepicker('dp', new DateTimeImmutable('2026-12-11'));
        $slider = $root->slider('sl', 0.0, 100.0, 42.0);
        $prog = $root->progressBar('pb', 0.5);
        $spin = $root->spinner('sp', true);
        $sep = $root->separator('sep', true);
        $spacer = $root->spacer('gap');
        $link = $root->link('lnk', 'NASA', 'https://nasa.gov');
        $img = $root->image('img', null);

        /** @var GTKTable $table */
        $table = $root->table('tbl', [new TableColumn('name', 'Name')], [['name' => 'Alpha'], ['name' => 'Beta']]);
        $table->setSelectedRow(1);
        expect($table->native())->toBeInstanceOf(GtkColumnView::class)
            ->and($table->selectionModel()->getSelected())->toBe(1);

        $tree = $root->tree('tree', [new TreeNode('root1', 'Root', [new TreeNode('child1', 'Child')], expanded: true)]);
        $list = $root->listView('list', [new ListRow('r1', 'First'), new ListRow('r2', 'Second')]);
        $cv = $root->collectionView('cv', [new CollectionItem('c1', 'Tile 1'), new CollectionItem('c2', 'Tile 2')]);

        $row = $root->row('r', 4);
        $overlay = $root->overlay('ov');
        $scroll = $root->scrollView('sv');
        $split = $root->splitView('split', true, 0.5);
        $split->setPosition(0.3);
        $split->label('split-left', 'Left');
        $split->label('split-right', 'Right');
        $tabs = $root->tabView('tabs', ['First', 'Second'], 0);
        $tabs->label('t1', 'Tab 1');
        $tabs->label('t2', 'Tab 2');
        $tabs->setSelected(1);
        $grid = $root->grid('grid', 2, 4);
        $flow = $root->flow('flow', 4);
        $fixed = $root->fixed('fixed');

        // Each widget's value, read back from GTK itself.
        expect($btn->native())->toBeInstanceOf(GtkButton::class)
            ->and($btn->textWidget()->getText())->toBe('Tap')
            ->and($input->native()->getBuffer()->getText())->toBe('updated')
            ->and($cb->native()->getLabel())->toBe('Accept')
            ->and($cb->native()->getActive())->toBeTrue()
            ->and($toggle->native()->getActive())->toBeTrue()
            ->and($tbtn->native()->getActive())->toBeTrue()
            ->and($slider->native()->getValue())->toBe(42.0)
            ->and($prog->native()->getFraction())->toBe(0.5)
            ->and($spin->native()->getSpinning())->toBeTrue()
            ->and($link->native()->getUri())->toBe('https://nasa.gov')
            ->and($grid->native()->getColumnSpacing())->toBe(4)
            ->and($flow->spacing())->toBe(4)
            ->and($tabs->native()->getNPages())->toBe(2)
            ->and($tabs->native()->getCurrentPage())->toBe(1)
            ->and($tree->native())->toBeInstanceOf(GtkListView::class)
            ->and($list->native())->toBeInstanceOf(GtkListView::class)
            ->and($dp->native())->toBeInstanceOf(GtkCalendar::class)
            ->and($dp->native()->getDate()->getDayOfMonth())->toBe(11)
            ->and($spacer->native())->toBeInstanceOf(GtkBox::class);

        $kit->setTitle('Renamed GTK');
        expect($window->nativeWindow()->getTitle())->toBe('Renamed GTK');

        // A value set from PHP is not reported back as a person's change.
        $windowBridge->commit(0.05);
        $echoed = $toolkitBridge->mailbox()->drain();
        expect(array_values(array_intersect(array_map(static fn(object $m): string => $m::class, $echoed), [TextChanged::class, SelectionChanged::class, RowSelected::class, TabSelected::class])))->toBe([]);

        // What a person does, raised through GTK's own calls. The link is not activated: that opens a browser.
        g_signal_emit_by_name($btn->native(), 'clicked');
        $input->native()->getBuffer()->setText('typed', -1);
        g_signal_emit_by_name($input->native(), 'activate');
        $area->native()->getBuffer()->setText('typed body', -1);
        $combo->entry()->getBuffer()->setText('free text', -1);
        $cb->native()->setActive(false);
        $toggle->native()->setActive(false);
        $tbtn->native()->setActive(false);
        $seg->native()->getFirstChild()->setActive(true);
        $slider->native()->setValue(7.0);
        $dd->native()->setSelected(0);
        $dp->native()->selectDay(GDateTime::newLocal(2026, 12, 25, 0, 0, 0.0));
        $table->selectionModel()->setSelected(0);
        $tree->selectionModel()->setSelected(1);
        $list->selectionModel()->setSelected(1);
        g_signal_emit_by_name($list->native(), 'activate', 1);
        $tabs->native()->setCurrentPage(0);
        // A person moves the divider of a split view that has been laid out.
        for ($turn = 0; $turn < 60 && $split->native()->getPosition() !== (int) round(0.3 * $split->native()->getWidth()); $turn++) {
            $windowBridge->commit(0.02);
        }
        expect($split->native()->getWidth())->toBeGreaterThan(0)
            ->and($split->native()->getPosition())->toBe((int) round(0.3 * $split->native()->getWidth()));
        $split->native()->setPosition((int) round(0.6 * $split->native()->getWidth()));
        $window->nativeWindow()->setDefaultSize(640, 500);
        $window->nativeWindow()->present();

        $byPath = [];
        $windowMail = [];
        for ($turn = 0; $turn < 60 && !in_array(WindowResized::class, $windowMail, true); $turn++) {
            $windowBridge->commit(0.05);
            foreach ($toolkitBridge->mailbox()->drain() as $m) {
                if (property_exists($m, 'path')) {
                    $byPath[$m->path][] = $m::class;
                } else {
                    $windowMail[] = $m::class;
                }
            }
        }

        expect($byPath[$btn->path()] ?? [])->toBe([ButtonClicked::class])
            ->and($byPath[$input->path()] ?? [])->toBe([TextChanged::class, TextSubmitted::class])
            ->and($input->value())->toBe('typed')
            // GTK reports a whole text replaced in a buffer as a delete and then an insert.
            ->and(array_values(array_unique($byPath[$area->path()] ?? [])))->toBe([TextChanged::class])
            ->and($area->value())->toBe('typed body')
            ->and($byPath[$combo->path()] ?? [])->toBe([TextChanged::class])
            ->and($combo->value())->toBe('free text')
            ->and($byPath[$cb->path()] ?? [])->toBe([Toggled::class])
            ->and($cb->isChecked())->toBeFalse()
            ->and($byPath[$toggle->path()] ?? [])->toBe([Toggled::class])
            ->and($byPath[$tbtn->path()] ?? [])->toBe([Toggled::class])
            ->and($byPath[$seg->path()] ?? [])->toBe([SelectionChanged::class])
            ->and($seg->selected())->toBe(0)
            ->and($byPath[$slider->path()] ?? [])->toBe([ValueChanged::class])
            ->and($slider->value())->toBe(7.0)
            ->and($byPath[$dd->path()] ?? [])->toBe([SelectionChanged::class])
            ->and($dd->selected())->toBe(0)
            ->and($byPath[$dp->path()] ?? [])->toBe([DateChanged::class])
            ->and($dp->date()->format('Y-m-d'))->toBe('2026-12-25')
            ->and($byPath[$table->path()] ?? [])->toBe([RowSelected::class])
            ->and($table->selectedRow())->toBe(0)
            ->and($byPath[$tree->path()] ?? [])->toBe([NodeSelected::class])
            ->and($tree->selected())->toBe('child1')
            ->and($byPath[$list->path()] ?? [])->toBe([ItemActivated::class])
            ->and($list->selected())->toBe('r2')
            ->and($byPath[$tabs->path()] ?? [])->toBe([TabSelected::class])
            ->and($tabs->selected())->toBe(0)
            ->and($byPath[$split->path()] ?? [])->toContain(SplitMoved::class)
            ->and($windowMail)->toContain(WindowResized::class);

        // A widget styled to a shape or a most size after its siblings are in stays in its place, and its
        // size is right in the pass that lays it out, at each width the window is given.
        $held = $root->column('held', spacing: 10);
        $held->setStyle(Style::empty()->withFill(Fill::HORIZONTAL));
        $above = $held->label('above', 'Above');
        $picture = $held->overlay('picture');
        $capped = $held->column('capped');
        $capped->label('text', 'Capped');
        $below = $held->label('below', 'Below');
        // A row that sits at the start is as wide as its parent once something in it fills.
        $line = $held->row('line');
        $line->setStyle(Style::empty()->withAlign(Alignment::parse('start center')));
        $line->slider('days', 0.0, 6.0, 6.0)->setStyle(Style::empty()->withFill(Fill::HORIZONTAL));
        $picture->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withAspectRatio(2.0)->withMaxSize(new Size(0, 260)));
        $capped->setStyle(Style::empty()->withFill(Fill::HORIZONTAL)->withMaxSize(new Size(200, 0))->withAlign(Alignment::parse('center')));

        $standing = $above->native()->getNextSibling();
        expect($standing)->toBe($picture->native()->getParent())
            ->and($standing->getNextSibling())->toBe($capped->native()->getParent())
            ->and($standing->getNextSibling()->getNextSibling())->toBe($below->native());

        foreach ([460, 600, 420] as $width) {
            $window->nativeWindow()->setDefaultSize($width, 500);
            for ($turn = 0; $turn < 60 && $window->nativeWindow()->getWidth() !== $width; $turn++) {
                $windowBridge->commit(0.02);
            }
            $across = $held->native()->getWidth();
            expect($window->nativeWindow()->getWidth())->toBe($width)
                ->and($picture->native()->getWidth())->toBe($across)
                ->and($picture->native()->getHeight())->toBe(min(260, (int) round($across / 2)))
                ->and($line->native()->getWidth())->toBe($across)
                ->and($capped->native()->getWidth())->toBe(200)
                ->and($capped->native()->computeBounds($held->native(), $bounds))->toBeTrue()
                ->and((int) $bounds->origin->x)->toBe(intdiv($across - 200, 2));
        }

        // Hidden, it takes no room: its holder goes with it.
        $picture->hide();
        expect($standing->getVisible())->toBeFalse();
        $picture->show();
        expect($standing->getVisible())->toBeTrue();

        // Options carry icons, on the closed dropdown and on the rows of its list, where a tick is on the chosen one.
        $sorted = $held->dropdown('sorted', ['Up', 'Down', 'Plain'], 0);
        $sorted->setIcons([new OptionIcon('go-up-symbolic'), new OptionIcon('go-down-symbolic'), null])->setIconOnly(true);
        $rows = static function (GtkWidget $in) use (&$rows): array {
            $found = [];
            for ($child = $in->getFirstChild(); !is_null($child); $child = $child->getNextSibling()) {
                $text = $child->getNextSibling();
                if ($child instanceof GtkImage && $text instanceof GtkLabel) {
                    $found[] = [$child->getIconName(), $text->getText(), $text->getVisible(), $text->getNextSibling()?->getOpacity()];
                }
                $found = [...$found, ...$rows($child)];
            }

            return $found;
        };
        $windowBridge->commit(0.05);
        expect($rows($sorted->native()))->toContain(['go-up-symbolic', 'Up', false, null]);

        g_signal_emit_by_name($sorted->native(), 'activate');
        for ($turn = 0; $turn < 60 && count($rows($sorted->native())) < 4; $turn++) {
            $windowBridge->commit(0.02);
        }
        expect($rows($sorted->native()))->toContain(['go-up-symbolic', 'Up', true, 1.0])
            ->toContain(['go-down-symbolic', 'Down', true, 0.0]);

        $sorted->native()->setSelected(1);
        $windowBridge->commit(0.05);
        expect($sorted->selected())->toBe(1)
            ->and($rows($sorted->native()))->toContain(['go-down-symbolic', 'Down', false, null])
            ->toContain(['go-up-symbolic', 'Up', true, 0.0])
            ->toContain(['go-down-symbolic', 'Down', true, 1.0]);

        $sorted->setIcons([]);
        $windowBridge->commit(0.05);
        expect(array_filter($rows($sorted->native()), static fn (array $row): bool => $row[0] === 'go-down-symbolic'))->toBe([]);

        $held->remove();
        $windowBridge->commit(0.02);
        $toolkitBridge->mailbox()->drain();

        // The window is asked to close through GTK; the kit refuses and says so.
        $window->nativeWindow()->close();
        $windowBridge->commit(0.05);
        $closing = array_map(static fn(object $m): string => $m::class, $toolkitBridge->mailbox()->drain());
        expect($closing)->toContain(WindowCloseRequested::class)
            ->and($window->status())->toBe(ProvisioningStatus::HYBRID);

        // A video and a recording, muted, play with their controls to the end: with GTK's media module where
        // this GTK has one, and through the configured player with ext-gstreamer.
        $own = GtkMediaFile::new()->typeName() !== 'GtkNoMediaFile';
        $config = $app->make('config');
        $recording = tempnam(sys_get_temp_dir(), 'recording');
        file_put_contents($recording, 'RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            .'data'.pack('V', 16000).str_repeat("\0", 16000));

        $heard = [];
        $until = static function (object $widget, string $class) use ($windowBridge, $toolkitBridge, &$heard): void {
            for ($turn = 0; $turn < 500 && !in_array($class, $heard[$widget->path()] ?? [], true); $turn++) {
                $windowBridge->commit(0.02);
                foreach ($toolkitBridge->mailbox()->drain() as $m) {
                    $heard[$m->path ?? ''][] = $m::class;
                }
            }
        };

        // GTK's own plays by itself where there is one. With no player named either, the widget says so.
        expect($toolkitBridge->primitiveFor(TKVideo::class))->toBe($own ? GTKVideo::class : GTKPlayerVideo::class);

        if (!$own) {
            $nothing = $root->video('nothing', dirname(__DIR__).'/Fixtures/red-then-blue.mp4');
            $until($nothing, VideoFailed::class);
            expect($heard[$nothing->path()])->toBe([VideoFailed::class]);
        }

        $drivers = new MediaPlayerManager($app);
        $app->registerInstance(MediaPlayerManager::class, $drivers);

        $drivers->extend('clip', static fn() => new ClipPlayer());

        foreach (($own ? ['gtk', 'player'] : ['player']) as $library) {
            $config->set('ui-toolkits.libraries.gtk.media', $library);
            $config->set('media.player', 'clip');

            $media = $root->column("media-{$library}", spacing: 6);
            $video = $media->video('clip', dirname(__DIR__).'/Fixtures/red-then-blue.mp4');
            $video->setMuted(true)->setControls(true)->play();
            $audio = $media->audio('talk', $recording);
            expect($audio->native()->getVisible())->toBeFalse();
            $audio->setMuted(true)->setControls(true)->play();
            $missing = $media->video('missing', '/no/such/film.mp4');

            $until($missing, VideoFailed::class);
            $until($video, VideoPlaying::class);
            for ($turn = 0; $turn < 100 && is_null($video->duration()); $turn++) {
                $windowBridge->commit(0.01);
            }
            $video->pause();
            $until($video, VideoPaused::class);
            expect($video)->toBeInstanceOf($library === 'gtk' ? GTKVideo::class : GTKPlayerVideo::class)
                ->and($video->isPlaying())->toBeFalse()
                ->and($video->duration())->toBe(1.0)
                ->and($video->native()->getWidth())->toBeGreaterThanOrEqual(320)
                ->and($video->native()->getHeight())->toBeGreaterThanOrEqual(180)
                ->and($audio->native()->getVisible())->toBeTrue();
            $video->seek(0.5)->play();
            $until($video, VideoEnded::class);
            $until($audio, AudioEnded::class);

            expect($heard[$video->path()])->toBe([VideoPlaying::class, VideoPaused::class, VideoPlaying::class, VideoEnded::class])
                ->and($heard[$audio->path()])->toBe([AudioPlaying::class, AudioEnded::class])
                ->and($heard[$missing->path()])->toBe([VideoFailed::class])
                ->and($video->position())->toBeGreaterThan(0.9);

            // The next one is as muted and as loud as the last.
            $video->setVolume(0.5)->setSource($recording);
            $windowBridge->commit(0.05);
            expect($video->isMuted())->toBeTrue()
                ->and($video->volume())->toBe(0.5);

            if ($library === 'gtk') {
                expect($video->native()->getChild()->getNextSibling()->getMediaStream()->getMuted())->toBeTrue();
            }
        }

        $window->close();
        expect($window->status())->toBe(ProvisioningStatus::UNPROVISIONED);
    } finally {
        if (isset($recording) && is_file($recording)) {
            unlink($recording);
        }
        $windowBridge->window('main')->close();
        $windowBridge->takeOffline();
    }
});
