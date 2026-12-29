<?php

namespace Jovian\UIToolkits\GTK\Menus;

use GtkWidget;
use Jovian\UIToolkits\GTK\UI\GTKCanvas;
use Surface\Contracts\Toolkits\Menus\StandardKind;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Toolkits\Menus\Shortcut;
use Surface\Toolkits\Menus\StandardItem;

/**
 * What a standard item of an Edit menu does with GTK: it runs the action GTK's text widgets have for it on
 * whatever has the keyboard, and gives a canvas the command.
 */
final readonly class EditingAction
{
    private function __construct(
        public string $action,
        public TextCommand $command,
        public Shortcut $shortcut,
    ) {}

    /**
     * The action of an item, or null when it posts its mail instead: it is not of an Edit menu, or the
     * application gave it an id of its own to hear it by.
     */
    public static function of(StandardItem $item): ?self
    {
        [$action, $command, $keys] = match ($item->standard) {
            StandardKind::UNDO => ['text.undo', TextCommand::UNDO, 'Primary+Z'],
            StandardKind::REDO => ['text.redo', TextCommand::REDO, 'Primary+Shift+Z'],
            StandardKind::CUT => ['clipboard.cut', TextCommand::CUT, 'Primary+X'],
            StandardKind::COPY => ['clipboard.copy', TextCommand::COPY, 'Primary+C'],
            StandardKind::PASTE => ['clipboard.paste', TextCommand::PASTE, 'Primary+V'],
            StandardKind::SELECT_ALL => ['selection.select-all', TextCommand::SELECT_ALL, 'Primary+A'],
            default => [null, null, null],
        };

        return is_null($action) || $item->id !== StandardItem::make($item->standard)->id
            ? null
            : new self($action, $command, $item->shortcut ?? Shortcut::of($keys));
    }

    public function runOn(?GtkWidget $focused): bool
    {
        $canvas = GTKCanvas::ofWidget($focused);

        return is_null($canvas)
            ? ($focused?->activateActionVariant($this->action, null) ?? false)
            : $canvas->command($this->command);
    }
}
