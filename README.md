# jovian/topside-gtk

Build GTK 4 interfaces with [Venusian Topside](https://github.com/VenusianPHP/topside) on Linux and macOS. Open a window for native widgets and menus, or stage one for a drawing surface. The same window bridge delivers keyboard, text and pointer input to Topside.

## Requirements

- PHP `~8.4.27 || ^8.5.12` (including 8.6), mbstring and [ext-gtk](https://github.com/php-io-extensions/gtk) `^0.12.1`.
- GTK 4.12 or newer and a graphical session.
- A descriptor-backed event loop for GTK's sleeper. Use `ext-epoll` on Linux or `ext-kqueue` on macOS.

## Install

Match the extensions to your PHP version and thread mode. These examples use PHP 8.4 NTS.

On Debian or Ubuntu with the [APT repository](https://github.com/php-io-extensions/apt) configured, install the native packages.

```bash
sudo apt install php8.4-gtk php8.4-epoll
```

On macOS, install GTK 4 and kqueue with Homebrew. From a [0.12.x checkout of the GTK extension](https://github.com/php-io-extensions/gtk/tree/0.12.x), run its installer for the PHP binary you use.

```bash
brew install gtk4 pkgconf php-io-extensions/tap/php8.4-kqueue
./install-macos.sh "$(brew --prefix php@8.4)/bin/php"
```

Verify the CLI module and install the driver in your Topside application once the Composer release is available.

```bash
php --ri gtk
composer require jovian/topside-gtk:^0.12.1
```

## Use

Venusian discovers [GTKServiceProvider](src/Providers/GTKServiceProvider.php) through Composer. For a toolkit application, select GTK in the application's environment.

```dotenv
UI_TOOLKITS_DEFAULT_LIBRARY=gtk
GTK_COLOR_SCHEME=auto
GTK_MEDIA_LIBRARY=auto
```

To add a widget window while the application's GTK bridge is online, use the two registered bridges. The window bridge manages the native window. The toolkit bridge builds its controls and delivers their events.

```php
use Surface\Contracts\Windowing\WindowOptions;

$window = $app['window-bridge:gtk']->window('preview');
if (!$window->open(new WindowOptions(title: 'Preview', width: 480, height: 320))) {
    throw new RuntimeException('Could not open the GTK preview.');
}

$kit = $app['toolkit-bridge:gtk']->kit($window);
$body = $kit->column('body', spacing: 8, padding: 12);
$body->label('heading', 'Preview');
$body->button('refresh', 'Refresh');
```

For a staged application, select `WINDOW_STAGES_DEFAULT_LIBRARY=gtk`. Queue a `PixelSurface` before calling `stage()`. GTK presents frames through a `GtkPicture`. Wait for layout before using the surface dimensions. For a drawing area inside a widget window, use a canvas.

Close each window before taking the bridge offline. GTK remains initialized for the life of the process.

## Config

[config/gtk.php](config/gtk.php) supplies the GTK settings under `ui-toolkits.libraries.gtk`.

| Setting | Behaviour |
|---|---|
| `GTK_COLOR_SCHEME` | `auto` follows the system appearance. Use `light` or `dark` to override it. |
| `GTK_MEDIA_LIBRARY` | `auto` uses GTK's media module when available and falls back to Topside's configured player. Select `gtk` or `player` to choose explicitly. |
| `MEDIA_PLAYER` | Name of a registered Topside media driver for player-backed audio and video widgets. |

On Ubuntu, `libgtk-4-media-gstreamer` provides GTK's native media backend. The player path uses Topside's media contract. On macOS, optional `ext-appkit` supports native canvas overlays and Dock icon cleanup.

## Testing

The [runbook](.okf/runbooks/testing.md) lists the window-free checks and individual window tests. [CI](.github/workflows/tests.yml) runs PHP 8.4, 8.5 and 8.6, both NTS and ZTS, on macOS Sequoia and on Ubuntu 24.04 for x86 and Arm64. Ubuntu uses Xvfb and a separate D-Bus session per test file.

See [SECURITY.md](SECURITY.md) for private reporting and [LICENSE](LICENSE) for the MIT license.
