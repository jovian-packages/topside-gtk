<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use Closure;
use GSettings;
use GtkSettings;
use GSettingsSchemaSource;
use Surface\Contracts\Windowing\Appearance;

/**
 * Light or dark, for every window at once: GTK draws an application from one theme, so the appearance one
 * window is given is what all of them have. GTK does not follow the desktop's own choice, which is read
 * from its settings where it keeps one.
 */
class GTKAppearance
{
    /** The settings the desktop keeps its choice in. */
    protected string $schema = 'org.gnome.desktop.interface';

    /** The desktop's settings, while the application is as the system is. */
    private ?GSettings $desktop = null;

    /** The handler that hears the desktop's choice change. */
    private int $following = 0;

    public function apply(Appearance $appearance): bool
    {
        $settings = GtkSettings::getDefault();

        if (is_null($settings)) {
            return false;
        }

        $this->unfollow();

        if ($appearance === Appearance::SYSTEM) {
            $this->follow($settings);
        }

        $this->draw($settings, $appearance === Appearance::DARK || ($appearance === Appearance::SYSTEM && $this->isDesktopDark()));

        return true;
    }

    public function shown(): ?Appearance
    {
        $settings = GtkSettings::getDefault();

        if (is_null($settings)) {
            return null;
        }

        $isDark = g_object_get_property($settings, $this->property()) === $this->value(true)
            || str_ends_with((string) g_object_get_property($settings, 'gtk-theme-name'), '-dark');

        return $isDark ? Appearance::DARK : Appearance::LIGHT;
    }

    /**
     * Calls $changed each time the application begins to be drawn another way.
     *
     * @param Closure(): void $changed
     * @return Closure(): void stops it
     */
    public function watch(Closure $changed): Closure
    {
        $settings = GtkSettings::getDefault();

        if (is_null($settings)) {
            return static fn () => null;
        }

        $handlers = array_map(
            static fn (string $property): int => g_signal_connect($settings, "notify::{$property}", static function () use ($changed): void {
                $changed();
            }),
            [$this->property(), 'gtk-theme-name'],
        );

        return static function () use ($settings, $handlers): void {
            foreach ($handlers as $handler) {
                g_signal_handler_disconnect($settings, $handler);
            }
        };
    }

    private function follow(GtkSettings $settings): void
    {
        $schema = GSettingsSchemaSource::getDefault()?->lookup($this->schema, true);

        if ($schema?->hasKey('color-scheme')) {
            $this->desktop = GSettings::new($this->schema);
            $this->following = g_signal_connect($this->desktop, 'changed::color-scheme', function () use ($settings): void {
                $this->draw($settings, $this->isDesktopDark());
            });
        }
    }

    private function unfollow(): void
    {
        if (!is_null($this->desktop)) {
            g_signal_handler_disconnect($this->desktop, $this->following);
            $this->desktop = null;
        }
    }

    private function isDesktopDark(): bool
    {
        return $this->desktop?->getString('color-scheme') === 'prefer-dark';
    }

    private function draw(GtkSettings $settings, bool $isDark): void
    {
        // A theme named for being dark, as Ubuntu's Yaru-dark, has no light side: the theme it is the dark side
        // of has both.
        $theme = (string) g_object_get_property($settings, 'gtk-theme-name');

        if (str_ends_with($theme, '-dark')) {
            g_object_set_property($settings, 'gtk-theme-name', substr($theme, 0, -strlen('-dark')));
        }

        g_object_set_property($settings, $this->property(), $this->value($isDark));
    }

    /** GTK 4.20 has a color scheme in place of the preference for a dark theme, and warns about the old one. */
    private function hasScheme(): bool
    {
        return [gtk_get_major_version(), gtk_get_minor_version()] >= [4, 20];
    }

    private function property(): string
    {
        return $this->hasScheme() ? 'gtk-interface-color-scheme' : 'gtk-application-prefer-dark-theme';
    }

    /**
     * What the property is set to: with a scheme, GTK_INTERFACE_COLOR_SCHEME_DARK or _LIGHT.
     */
    private function value(bool $isDark): bool|int
    {
        return $this->hasScheme() ? ($isDark ? 2 : 3) : $isDark;
    }
}
