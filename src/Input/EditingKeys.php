<?php

namespace Jovian\UIToolkits\GTK\Input;

use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;

/**
 * The editing command a key gives, as GTK's own text widgets have it. GTK tells a widget of ours only the
 * key, so the table is here. The numbers are GDK's, from gdkkeysyms.h.
 */
final class EditingKeys
{
    /**
     * @param bool $word whether the key that moves by words is held: Control, and Option on a Mac
     * @param bool $primary whether the key of shortcuts is held: Control, and Command on a Mac
     * @return array{0: TextCommand, 1: ?TextMotion}|null null for a key that is no command
     */
    public static function command(int $keyval, bool $shift, bool $word, bool $primary): ?array
    {
        $motion = match ($keyval) {
            0xff51, 0xff96 => $word ? TextMotion::WORD_LEFT : TextMotion::LEFT,
            0xff53, 0xff98 => $word ? TextMotion::WORD_RIGHT : TextMotion::RIGHT,
            0xff52, 0xff97 => $word ? TextMotion::PARAGRAPH_BACKWARD : TextMotion::UP,
            0xff54, 0xff99 => $word ? TextMotion::PARAGRAPH_FORWARD : TextMotion::DOWN,
            0xff55, 0xff9a => TextMotion::PAGE_UP,
            0xff56, 0xff9b => TextMotion::PAGE_DOWN,
            0xff50, 0xff95 => $primary ? TextMotion::DOCUMENT_START : TextMotion::LINE_START,
            0xff57, 0xff9c => $primary ? TextMotion::DOCUMENT_END : TextMotion::LINE_END,
            default => null,
        };

        if (!is_null($motion)) {
            return [$shift ? TextCommand::SELECT : TextCommand::MOVE, $motion];
        }

        return match ($keyval) {
            0xff08 => [TextCommand::DELETE, match (true) {
                $word && $shift => TextMotion::PARAGRAPH_START,
                $word => TextMotion::WORD_BACKWARD,
                default => TextMotion::BACKWARD,
            }],
            0xffff, 0xff9f => match (true) {
                $word && $shift => [TextCommand::DELETE, TextMotion::PARAGRAPH_END],
                $word => [TextCommand::DELETE, TextMotion::WORD_FORWARD],
                $shift => [TextCommand::CUT, null],
                default => [TextCommand::DELETE, TextMotion::FORWARD],
            },
            0xff63, 0xff9e => match (true) {
                $primary => [TextCommand::COPY, null],
                $shift => [TextCommand::PASTE, null],
                default => null,
            },
            0xff0d, 0xff8d => $primary || $word ? null : [$shift ? TextCommand::LINE_BREAK : TextCommand::NEW_LINE, null],
            0xff09, 0xfe20 => $primary ? null : [$shift ? TextCommand::BACK_TAB : TextCommand::TAB, null],
            0xff1b => [TextCommand::CANCEL, null],
            default => $primary ? self::letter($keyval, $shift) : null,
        };
    }

    /**
     * @return array{0: TextCommand, 1: null}|null
     */
    private static function letter(int $keyval, bool $shift): ?array
    {
        $command = match ($keyval < 0x80 ? strtolower(chr($keyval)) : '') {
            'a' => $shift ? null : TextCommand::SELECT_ALL,
            'x' => $shift ? null : TextCommand::CUT,
            'c' => $shift ? null : TextCommand::COPY,
            'v' => $shift ? null : TextCommand::PASTE,
            'z' => $shift ? TextCommand::REDO : TextCommand::UNDO,
            'y' => $shift ? null : TextCommand::REDO,
            default => null,
        };

        return is_null($command) ? null : [$command, null];
    }
}
