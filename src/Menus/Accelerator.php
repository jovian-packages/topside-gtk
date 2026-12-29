<?php

namespace Jovian\UIToolkits\GTK\Menus;

use Surface\Contracts\Toolkits\Menus\ShortcutKey;
use Surface\Toolkits\Menus\Shortcut;

/**
 * A shortcut as GTK writes it: "<Control><Shift>s".
 */
final class Accelerator
{
    public static function of(Shortcut $shortcut, ?bool $mac = null): string
    {
        $primary = ($mac ?? PHP_OS_FAMILY === 'Darwin') ? '<Meta>' : '<Control>';
        $modifiers = array_unique(array_filter([
            $shortcut->primary ? $primary : null,
            $shortcut->ctrl ? '<Control>' : null,
            $shortcut->alt ? '<Alt>' : null,
            $shortcut->shift ? '<Shift>' : null,
        ]));

        return implode('', $modifiers).self::key($shortcut->key);
    }

    /**
     * Whether it is a key with no modifier but Shift, which means something in a text field.
     */
    public static function isPlain(Shortcut $shortcut): bool
    {
        return !$shortcut->primary && !$shortcut->ctrl && !$shortcut->alt && !$shortcut->key->isFunctionKey();
    }

    private static function key(ShortcutKey $key): string
    {
        return match ($key) {
            ShortcutKey::MINUS => 'minus',
            ShortcutKey::EQUALS => 'equal',
            ShortcutKey::LEFT_BRACKET => 'bracketleft',
            ShortcutKey::RIGHT_BRACKET => 'bracketright',
            ShortcutKey::BACKSLASH => 'backslash',
            ShortcutKey::SEMICOLON => 'semicolon',
            ShortcutKey::APOSTROPHE => 'apostrophe',
            ShortcutKey::GRAVE => 'grave',
            ShortcutKey::COMMA => 'comma',
            ShortcutKey::PERIOD => 'period',
            ShortcutKey::SLASH => 'slash',
            ShortcutKey::SPACE => 'space',
            ShortcutKey::ENTER => 'Return',
            ShortcutKey::BACKSPACE => 'BackSpace',
            ShortcutKey::PAGE_UP => 'Page_Up',
            ShortcutKey::PAGE_DOWN => 'Page_Down',
            default => strlen($key->value) === 1 ? strtolower($key->value) : $key->value,
        };
    }
}
