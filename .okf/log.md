# jovian/topside-gtk Update Log

## 2026-12-26
* **CI** is three jobs with every PHP inside each: Sequoia, and Noble on Arm64 and x86. The code supports 32-bit systems, most of which run with no frontend, so CI does not run them. Extensions come from PIE on Sequoia and from apt on Noble. Sequoia loads ext-appkit, so the overlay and Dock paths run. The suite requires `venusian/topside` ^0.12.1. [testing](/runbooks/testing.md)

## 2026-12-24
* **0.12.1**: a shape and a most size are answered in GTK's own layout pass by `Toolkits\WidgetHolder`, and a transition is a CSS animation whose keyframes carry its start, so neither runs a timer. A shape that fills both ways takes its height from its width, as the other toolkits do. A scroll view reports the size it shows when it is laid out and resized as well as when it scrolls, and its content no longer holds the window open on an axis that does not scroll. A row or a column that holds a child filling along it takes the room along its axis, as one with a spacer does. A search field's icon is no longer a stop for the keyboard. A grid moves every child a reorder passes. A dropdown shows its options' icons, on the closed dropdown and in its list, through GTK's list item factories. Requires `ext-gtk` ^0.12.1. [overview](/overview.md)

## 2026-12-21

* Restored `src/UI/` and `src/Menus/` after the intermediate move. The uppercase `GTK` filenames now match their class declarations under the original PSR-4 mapping.

* Moved widgets and menus under `src/Toolkits/` with explicit PSR-4 mappings. The paths now change even on case-insensitive filesystems. Public class names and widget behaviour stay the same.

* GTK tests now run file by file. A test-only player decodes local fixtures through ext-gstreamer and supplies video frames to the GTK widgets. CI also requires GTK's own media module. On macOS PHP 8.4 NTS all 30 tests passed with 316 assertions. The four window-free files passed on PHP 8.5 and 8.6 NTS too. See [testing](runbooks/testing.md).
* **0.12.0**: promoted with venusian/topside and venusian/framework 0.12. Requires `ext-gtk`, `venusian-surface/*` and `venusian-voyager/*` at ^0.12.0; Pest 5; CI clones the 0.12.x branches. The commit-wait timing test is gone and the sleeper tests assert that the pipe, not the guard timer, ends the loop's wait. `Feature/GTKToolkitWidgetsTest` no longer asserts window focus, which the window manager grants only when no earlier window had it. [overview](/overview.md)

## 2026-12-15
* **Media by a player**: `GTKPlayerVideo` and `GTKPlayerAudio` play with the driver `config.media.player` names, chosen by `media` in `config/gtk.php`. Requires `venusian-surface/media`. `Feature/GTKToolkitWidgetsTest` plays both ways in its one window: passed on gamingpc with both PHPs, GTK's module and `topside-gstreamer`; on macOS with `zhp` and `topside-gstreamer`. [overview](/overview.md)
* **Media**: `GTKVideo` and `GTKAudio`, over `GtkMediaFile` (design `designs/media.md` in venusian/topside, step 6). They need ext-gtk with `GtkMediaControls`. `Feature/GTKToolkitWidgetsTest` plays both, muted, in its one window: passed on gamingpc (GTK 4.14) with both PHPs; on macOS with `zhp` both fail with GTK's reason, as the test asks. The same path ran on the Pi (GTK 4.18). [overview](/overview.md)

## 2026-12-14
* **Input**: `GTKInput`, topside's `gtk` input driver: capture-phase controllers for keys on the window and the pointer on its content, text from an input method context on Linux and from a press's keyval on macOS, GTK's macOS null key passed over. Requires `venusian-surface/input`. `GTKInputTest` passed on the Mac, gamingpc and fnk. [input](/input.md)
* **Staged pixels**: a window staged for a `PixelSurface` holds a `GtkPicture` as its child and shows each frame on it through `Drawing\PicturePixels`, which the canvas now shares (design `designs/presenting.md` in venusian/topside, step 9). The surface is measured by the picture, not the `GdkSurface`, so a title bar GTK draws itself is not counted, and is 0 until GTK lays the picture out. On macOS a staged window gives the application an `app.quit` action when it has none: GTK binds Cmd+Q and its menu's Quit to it, and its delegate's `applicationShouldTerminate:` runs it and cancels the terminate, or answers `NSTerminateNow` without it, which ends the process before the application's shutdown (`gtkapplication-quartz.c`, GTK 4.24.1). The action raises a close request on each window; `takeOffline()` takes it back unless a menu bar has given its own. `GTKStagedPixelsTest` opens one window; it passes on the Mac (GTK 4.24, 40 assertions), gamingpc (4.14, X11) and fnk (4.18, Wayland), 37 there.

## 2026-12-10
* **Requirements**: `composer.json` requires what `src/` imports: `venusian-surface/contracts`, `drawing` and `windowing` from 0.11.6, `venusian-voyager/contracts` and `nuts-and-bolts` from 0.11.2. `ext-appkit` is suggested for the Dock action; `ext-posi` is dropped, nothing uses it. [overview](/overview.md)
* **Drawing surface**: the window hosts a `Surface\Contracts\Drawing\DrawingSurface` queued before `stage()` (design `designs/drawing-surface.md` in venusian/topside). Every surface is given the native handle of the window's `GdkSurface` on the running backend: `GdkMacosSurface::getNativeWindow()` (`COCOA_WINDOW`), `GdkX11Surface::getXid()` with `GdkX11Display::getXdisplay()`, `GdkWaylandSurface::getWlSurface()` with `GdkWaylandDisplay::getWlDisplay()`. GTK lends no memory and has no creation switch for a named API, so a named one is refused before a window is made. Size: the `GdkSurface` width and height × `getScale()`; until the window is mapped GDK reports 0 on macOS and 1 x 1 on X11, and the bridge's `commit()` reshapes the surface when the real size arrives. `open()` refuses while a surface is queued. Requires `venusian-surface/drawing`. [testing](/runbooks/testing.md)

## 2026-12-09
* **Creation**: bundle seeded for the connection phase of 0.11 — [overview](/overview.md), [connecting](/connecting.md), [testing](/runbooks/testing.md). `GTKWindowBridge` over `GTKWindowingAPI`; 7 passed on Homebrew PHP 8.4 ZTS.
