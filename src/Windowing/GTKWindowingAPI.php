<?php

namespace Jovian\UIToolkits\GTK\Windowing;

use GtkSettings;
use GtkApplication;
use GApplicationFlags;
use GIOCondition;
use GMainContext;
use GtkWindow;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Drawing\ShaderSurface;
use Surface\Windowing\WindowingAPI;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\NativeHandleKind;

class GTKWindowingAPI extends WindowingAPI
{
    /**
     * The application GTK's windows join on macOS, where the menu bar belongs to the application
     * and is shown by the system. Null elsewhere, and until joinApplication() has made it.
     */
    private static ?GtkApplication $application = null;

    public function checkInit(): bool
    {
        return gtk_init_check();
    }

    /**
     * On macOS, registers the application whose menu bar the system shows. A window made after
     * this joins it. Elsewhere a window carries its own bar and no application is made.
     */
    public function joinApplication(string $id): void
    {
        if (PHP_OS_FAMILY === 'Darwin' && is_null(self::$application)) {
            $application = GtkApplication::new($id, GApplicationFlags::NON_UNIQUE);

            if ($application && $application->register(null)) {
                self::$application = $application;
            }
        }
    }

    public static function application(): ?GtkApplication
    {
        return self::$application;
    }

    /**
     * Holds GTK to a light or a dark appearance, or for 'auto' to the system's.
     *
     * From 4.20 GTK has one setting for the scheme and reads the system's itself where its backend
     * can; where it cannot (it reports the scheme as unsupported), and on an older GTK, the system
     * is asked here.
     */
    public function applyColorScheme(string $scheme): void
    {
        $settings = GtkSettings::getDefault();
        $hasSchemeSetting = (gtk_get_major_version() > 4) || (gtk_get_major_version() == 4 && gtk_get_minor_version() >= 20);
        $known = $hasSchemeSetting ? (int) g_object_get_property($settings, 'gtk-interface-color-scheme') : 0;

        // 2 is GTK_INTERFACE_COLOR_SCHEME_DARK and 3 is GTK_INTERFACE_COLOR_SCHEME_LIGHT.
        $dark = match ($scheme) {
            'dark' => true,
            'light' => false,
            default => match ($known) {
                2 => true,
                3 => false,
                default => $this->systemPrefersDark(),
            },
        };

        if ($hasSchemeSetting) {
            g_object_set_property($settings, 'gtk-interface-color-scheme', $dark ? 2 : 3);
        } else {
            g_object_set_property($settings, 'gtk-application-prefer-dark-theme', $dark);
        }
    }

    /**
     * Whether the system is set to a dark appearance, asked of the system itself.
     */
    private function systemPrefersDark(): bool
    {
        if (PHP_OS_FAMILY === 'Darwin') {
            // The key is absent in light mode, and holds "Dark" in dark mode.
            return trim((string) shell_exec('defaults read -g AppleInterfaceStyle 2>/dev/null')) === 'Dark';
        }

        return str_contains((string) shell_exec('gsettings get org.gnome.desktop.interface color-scheme 2>/dev/null'), 'prefer-dark');
    }

    /**
     * Why GTK cannot make a window to suit the surface, or null when it can. A window's content is the
     * same whatever draws on it, so GTK has no creation switch for a named graphics API.
     */
    public function unsuited(?DrawingSurface $surface): ?string
    {
        return (($surface instanceof ShaderSurface) && !is_null($surface->api))
            ? "GTK has no creation switch for [{$surface->api}]"
            : null;
    }

    /**
     * The size in pixels of the window's GdkSurface and its pixels per point. Until the window is mapped,
     * a few turns after it is shown, GDK reports a size of 0 on macOS and of 1 x 1 on X11.
     */
    public function measure(GtkWindow $window): SurfaceGeometry
    {
        $surface = $window->getSurface();
        $scale = $surface?->getScale() ?? 1.0;

        return new SurfaceGeometry(
            (int) round(($surface?->getWidth() ?? 0) * $scale),
            (int) round(($surface?->getHeight() ?? 0) * $scale),
            $scale,
        );
    }

    /**
     * The native handle of the window's GdkSurface on the backend GDK is running on: its NSWindow on
     * macOS, its window id and the Xlib Display on X11, its wl_surface and the wl_display on Wayland.
     */
    public function nativeHandle(GtkWindow $window): ?NativeHandle
    {
        $surface = $window->getSurface();
        $display = $window->getDisplay();

        [$kind, $address, $connection] = match(true) {
            $surface instanceof \GdkMacosSurface => [NativeHandleKind::COCOA_WINDOW, $surface->getNativeWindow(), 0],
            $surface instanceof \GdkX11Surface => [NativeHandleKind::X11_WINDOW, $surface->getXid(), $display instanceof \GdkX11Display ? $display->getXdisplay() : 0],
            $surface instanceof \GdkWaylandSurface => [NativeHandleKind::WAYLAND_SURFACE, $surface->getWlSurface(), $display instanceof \GdkWaylandDisplay ? $display->getWlDisplay() : 0],
            default => [null, 0, 0],
        };

        return ($kind && ($address != 0)) ? new NativeHandle($kind, $address, $connection) : null;
    }

    /**
     * A window with these options, not yet shown.
     *
     * @return GtkWindow|false false when GTK made no window
     */
    public function createWindow(WindowOptions $options): GtkWindow|false
    {
        $results = false;
        $window = GtkWindow::new();

        if($window)
        {
            if (self::$application) {
                $window->setApplication(self::$application);
            }

            $window->setTitle($options->title);
            $window->setDefaultSize($options->width, $options->height);
            g_object_set_property($window, 'decorated', $options->bordered);
            g_object_set_property($window, 'resizable', $options->resizable);
            $results = $window;
        }

        return $results;
    }

    public function showWindow(GtkWindow $window): bool
    {
        $window->present();

        return $window->getVisible();
    }

    public function closeWindow(GtkWindow $window): bool
    {
        $window->destroy();

        return !$window->getVisible();
    }

    public function windowIsVisible(GtkWindow $window): bool
    {
        return $window->getVisible();
    }

    /**
     * Runs GLib's default main context until nothing is waiting. With nothing waiting to begin with, it
     * first blocks for up to $wait seconds, on a timeout that is removed when something else arrives sooner.
     */
    public function processEvents(float $wait): void
    {
        $context = GMainContext::default();

        if($wait > 0 && !$context->pending())
        {
            $elapsed = false;
            $timeout = g_timeout_add((int) ceil($wait * 1000), function() use (&$elapsed): bool {
                $elapsed = true;

                return G_SOURCE_REMOVE;
            });

            $context->iteration(true);

            if(!$elapsed)
            {
                g_source_remove($timeout);
            }
        }

        while($context->pending())
        {
            $context->iteration(false);
        }
    }

    /**
     * Watches a descriptor on GLib's default main context until it next turns readable. The watch reports
     * once and is gone, so a descriptor that stays readable cannot keep the context busy.
     *
     * @param callable $reported called as $reported(): void when it turns readable
     * @return int the source's tag, or 0 when GLib added none
     */
    public function watchDescriptor(int $descriptor, callable $reported): int
    {
        return g_unix_fd_add($descriptor, GIOCondition::IN, function() use ($reported): bool {
            $reported();

            return false;
        });
    }

    public function unwatchDescriptor(int $tag): bool
    {
        return g_source_remove($tag);
    }
}
