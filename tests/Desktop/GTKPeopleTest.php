<?php

use Psr\Log\AbstractLogger;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Drawing\PixelSurface;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasEvent;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Tab;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Menus\Toggle;
use Jovian\UIToolkits\GTK\Input\EditingKeys;
use Jovian\UIToolkits\GTK\Menus\Accelerator;
use Jovian\UIToolkits\GTK\Menus\GTKMenuBar;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitBridge;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowBridge;

/*
 * What a person does with the widgets, as their signals tell it: one real window in the whole file.
 */

it('writes shortcuts as GTK reads them', function (string $spec, string $written, bool $plain) {
    expect(Accelerator::of(Shortcut::of($spec), false))->toBe($written)
        ->and(GtkShortcutTrigger::parseString($written))->not->toBeNull()
        ->and(Accelerator::isPlain(Shortcut::of($spec)))->toBe($plain);
})->with([
    ['Primary+S', '<Control>s', false], ['Primary+Shift+[', '<Control><Shift>bracketleft', false], ['Alt+Enter', '<Alt>Return', false],
    ['Primary+Ctrl+Right', '<Control>Right', false], ['F5', 'F5', false], ['Backspace', 'BackSpace', true], ['PageUp', 'Page_Up', true],
]);

it('makes GTK\'s editing commands of keys', function (int $keyval, bool $shift, bool $control, ?array $command) {
    expect(EditingKeys::command($keyval, $shift, $control, $control))->toBe($command);
})->with([
    'Left' => [0xff51, false, false, [TextCommand::MOVE, TextMotion::LEFT]],
    'Shift-Control-Right' => [0xff53, true, true, [TextCommand::SELECT, TextMotion::WORD_RIGHT]],
    'Control-Home' => [0xff50, false, true, [TextCommand::MOVE, TextMotion::DOCUMENT_START]],
    'Backspace' => [0xff08, false, false, [TextCommand::DELETE, TextMotion::BACKWARD]],
    'Return' => [0xff0d, false, false, [TextCommand::NEW_LINE, null]],
    'Escape' => [0xff1b, false, false, [TextCommand::CANCEL, null]],
    'Control-Z' => [ord('z'), false, true, [TextCommand::UNDO, null]],
    'Shift-Control-Z' => [ord('Z'), true, true, [TextCommand::REDO, null]],
    'z' => [ord('z'), false, false, null],
    'Control-S' => [ord('s'), false, true, null],
]);

it('hears a person on every widget the kit makes', function () {
    $log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    };
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', $log);
    $windows = new GTKWindowBridge($app);
    $windows->bringOnline();
    $toolkit = new GTKToolkitBridge($app);
    $api = $toolkit->api();

    try {
        $window = $windows->window('main');
        expect($window->open(new WindowOptions(title: 'People', width: 640, height: 520)))->toBeTrue();
        $kit = $toolkit->kit($window);
        $root = $kit->column('root', spacing: 6);
        $mail = fn (): array => array_map(fn (object $mail): string => new ReflectionClass($mail)->getShortName(), $kit->mailbox()->drain());
        $turn = function (Closure $done) use ($kit): void {
            $end = microtime(true) + 3.0;
            while (!$done() && microtime(true) < $end) {
                GMainContext::default()->iteration(false) || usleep(1000);
                $kit->settle();
            }
        };

        // A scroll bar moves with its value, and says where a person put it.
        $bar = $root->scrollBar('bar', horizontal: true, maximum: 100.0, page: 25.0, value: 40.0);
        $mail();
        expect($bar->native()->getAdjustment()->getUpper())->toBe(125.0)
            ->and($bar->native()->getAdjustment()->getValue())->toBe(40.0);
        $bar->setValue(60.0);
        expect($bar->native()->getAdjustment()->getValue())->toBe(60.0)->and($mail())->toBe([]);
        $bar->native()->getAdjustment()->setValue(75.0);
        expect($bar->value())->toBe(75.0)->and($mail())->toBe(['ScrollBarMoved']);
        $bar->setMaximum(0.0);
        expect($bar->native()->getSensitive())->toBeFalse();

        // Radio buttons are one group: one is on.
        $radio = $root->radioGroup('radio', ['One', 'Two', 'Three'], 1);
        $on = fn (): array => array_map(fn (GtkCheckButton $button): bool => $button->getActive(), $radio->buttons());
        $mail();
        expect($on())->toBe([false, true, false]);
        $radio->buttons()[2]->setActive(true);
        expect($radio->selected())->toBe(2)->and($on())->toBe([false, false, true])->and($mail())->toBe(['SelectionChanged']);
        $radio->setDisabledOptions([0]);
        expect($radio->buttons()[0]->getSensitive())->toBeFalse();

        // Tabs the view manages: a mark, a close button, and a place each.
        $tabs = $root->tabView('tabs', managed: true);
        $tabs->setClosable(true)->setReorderable(true);
        $first = $tabs->insertTab(0, 'first', new Tab('a', 'First', closable: false));
        $second = $tabs->insertTab(1, 'second', new Tab('b', 'Second'));
        $mail();
        $tabs->setTab($second, new Tab('b', 'Second', changed: true));
        expect($tabs->partsOf($second)['label']->getText())->toBe('• Second')
            ->and($tabs->partsOf($first)['close']->getVisible())->toBeFalse()
            ->and($tabs->partsOf($second)['close']->getVisible())->toBeTrue();
        g_signal_emit_by_name($tabs->partsOf($second)['close'], 'clicked');
        expect($mail())->toBe(['TabCloseRequested']);
        $tabs->native()->setCurrentPage(1);
        expect($tabs->selected())->toBe(1)->and($mail())->toBe(['TabSelected']);
        $second->moveTo(0);
        expect($tabs->native()->pageNum($api->outer($second)))->toBe(0)
            ->and($tabs->partsOf($second)['label']->getText())->toBe('• Second')
            ->and($tabs->selected())->toBe(0);
        $tabs->removeTab(1);
        expect($tabs->native()->getNPages())->toBe(1);

        // A flow has its children at their own widths, on as many lines as they need.
        $flow = $root->flow('flow', 4);
        foreach (['Short', 'A label that is a good deal longer', 'Mid size'] as $index => $text) {
            $flow->label("word-{$index}", $text);
        }
        $words = array_map(fn ($child): GtkWidget => $child->native(), $flow->children());
        $wide = array_map(fn (GtkWidget $word): int => $word->measure(GtkOrientation::HORIZONTAL, -1)['natural'], $words);
        $high = $words[0]->measure(GtkOrientation::VERTICAL, -1)['natural'];
        expect($flow->native()->measure(GtkOrientation::HORIZONTAL, -1)['natural'])->toBe(array_sum($wide) + 8)
            ->and($flow->native()->measure(GtkOrientation::VERTICAL, array_sum($wide) + 8)['natural'])->toBe($high)
            ->and($flow->native()->measure(GtkOrientation::VERTICAL, $wide[0] + $wide[1] + 4)['natural'])->toBe(2 * $high + 4);

        // The canvas, once GTK has laid it out.
        $canvas = $root->canvas('stage', new PixelSurface());
        $canvas->setStyle($canvas->style()->withMinSize(new Surface\Contracts\Toolkits\UI\Size(200, 120)));
        $canvas->setFocusable(true)->listen(...CanvasEvent::cases());
        $canvas->setCursors([new CanvasCursor(new Rect(0, 0, 50, 50), Cursor::TEXT)])->setTooltips([new CanvasTooltip(new Rect(0, 0, 50, 50), 'Here')]);
        $turn(fn (): bool => $canvas->drawable());
        expect($canvas->drawable())->toBeTrue();
        $mail();
        $controllers = fn (string $list): array => new ReflectionProperty($canvas, $list)->getValue($canvas);
        [$motion, $left] = $controllers('pointerControllers');
        [$keys] = $controllers('keyControllers');

        g_signal_emit_by_name($motion, 'enter', 10.0, 12.0);
        expect($canvas->native()->getTooltipText())->toBe('Here')->and($mail())->toBe(['CanvasEntered']);
        g_signal_emit_by_name($motion, 'motion', 90.0, 12.0);
        expect($canvas->native()->getTooltipText())->toBeNull()->and($mail())->toBe(['CanvasMoved']);

        g_signal_emit_by_name($left, 'pressed', 1, 90.0, 12.0);
        expect($canvas->focused())->toBeTrue()->and($window->nativeWindow()->getFocus())->toBe($canvas->native());
        g_signal_emit_by_name($left, 'released', 1, 91.0, 12.0);
        expect($mail())->toBe(['CanvasFocused', 'CanvasPressed', 'CanvasReleased']);

        $code = PHP_OS_FAMILY === 'Darwin' ? [123, 0] : [113, 38];
        expect(g_signal_emit_by_name($keys, 'key-pressed', 0xff51, $code[0], 0))->toBeTrue();
        g_signal_emit_by_name($keys, 'key-released', 0xff51, $code[0], 0);
        expect($mail())->toBe(['CanvasKeyPressed', 'CanvasCommanded', 'CanvasKeyReleased']);
        // Tab is the window's until the canvas takes it.
        expect(g_signal_emit_by_name($keys, 'key-pressed', 0xff09, 23, 0))->toBeFalse()->and($mail())->toBe([]);

        // A menu bar's items: their keys, their checkmarks, and an editing item for what has the keyboard.
        $ran = [];
        $bar = new GTKMenuBar($window->nativeWindow(), false);
        $bar->sync(MenuBar::make(Menu::make('Edit',
            Item::make('Save', 'file.save')->shortcut('Primary+S'),
            Toggle::make('Wrap', 'view.wrap', true),
            StandardItem::make(Surface\Contracts\Toolkits\Menus\StandardKind::SELECT_ALL),
        )), false, function (string $id) use (&$ran): void {
            $ran[] = $id;
        });
        $actions = new ReflectionProperty($bar, 'actions')->getValue($bar);
        expect($actions['m-view.wrap']->getState()->getBoolean())->toBeTrue();
        // What is on or enabled changes in the bar that is there, and other items come in another bar.
        $menus = fn (bool $wraps, string $save): MenuBar => MenuBar::make(Menu::make('Edit',
            Item::make($save, 'file.save')->shortcut('Primary+S'),
            Toggle::make('Wrap', 'view.wrap', $wraps),
            StandardItem::make(Surface\Contracts\Toolkits\Menus\StandardKind::SELECT_ALL),
        ));
        $run = function (string $id) use (&$ran): void {
            $ran[] = $id;
        };
        $bar->show();
        $widget = $bar->widget();
        $bar->sync($menus(false, 'Save'), false, $run);
        expect($bar->widget())->toBe($widget)
            ->and($actions['m-view.wrap']->getState()->getBoolean())->toBeFalse();
        $items = $widget->getMenuModel()->getNItems();
        $bar->sync($menus(true, 'Save All'), false, $run);
        expect($bar->widget())->not->toBe($widget)
            ->and($widget->getParent())->toBeNull()
            ->and($widget->getMenuModel()->getNItems())->toBe($items)
            ->and($bar->widget()->getParent())->not->toBeNull();
        $actions = new ReflectionProperty($bar, 'actions')->getValue($bar);
        $actions['m-file.save']->activate(null);
        $actions['m-view.wrap']->activate(null);
        expect($ran)->toBe(['file.save', 'view.wrap']);
        $actions['m-'.preg_replace('/[^A-Za-z0-9.-]/', '-', StandardItem::make(Surface\Contracts\Toolkits\Menus\StandardKind::SELECT_ALL)->id)]->activate(null);
        expect($mail())->toBe(['CanvasCommanded']);
        $bar->release();

        // A menu on the canvas answers once, with what was chosen or with nothing.
        $answers = [];
        $menu = Menu::make('', Item::make('Copy', 'row.copy'), Item::make('Delete', 'row.delete'));
        $answered = function (?string $id, ?string $option) use (&$answers): void {
            $answers[] = [$id, $option];
        };
        expect($api->showContextMenu($canvas, $menu, 20.0, 20.0, $answered))->toBeTrue();
        $open = $api->contextMenu();
        $open->popover()->activateActionVariant('context.m-row.delete', null);
        $open->popover()->popdown();
        $turn(function () use (&$answers): bool { return $answers !== []; });
        expect($answers)->toBe([['row.delete', null]])->and($api->contextMenu())->toBeNull();
        $api->showContextMenu($canvas, $menu, 20.0, 20.0, $answered);
        $api->closeContextMenu();
        $turn(function () use (&$answers): bool { return count($answers) === 2; });
        expect($answers)->toHaveCount(2)->and($answers[1])->toBe([null, null]);

        // A dialog's default and cancel buttons answer Return and Escape.
        // The column a dialog is made around is in no window yet.
        $content = new ReflectionMethod($kit, 'makeColumn')->invoke($kit, 'dialog');
        $dialog = $api->makeDialog($window, $content);
        $field = $content->textInput('name', 'x');
        $ok = $content->button('ok', 'OK');
        $ok->setRole(ButtonRole::DEFAULT);
        $content->button('no', 'Cancel')->setRole(ButtonRole::CANCEL);
        $dialog->show($field);
        expect($dialog->window()->getDefaultWidget())->toBe($ok->native())
            ->and($dialog->window()->getModal())->toBeTrue()
            ->and($dialog->window()->getTransientFor())->toBe($window->nativeWindow());
        $mail();
        g_signal_emit_by_name($dialog->window(), 'close-request');
        expect($mail())->toBe(['ButtonClicked']);
        $dialog->close();
        $content->remove();

        expect($log->records)->toBe([]);
    } finally {
        $windows->takeOffline();
    }
});
