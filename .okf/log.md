# jovian/topside-gtk Update Log

## 2026-12-10
* **Requirements**: `composer.json` requires what `src/` imports: `venusian-surface/contracts`, `drawing` and `windowing` from 0.11.6, `venusian-voyager/contracts` and `nuts-and-bolts` from 0.11.2. `ext-appkit` is suggested for the Dock action; `ext-posi` is dropped, nothing uses it. [overview](/overview.md)
* **Drawing surface**: the window hosts a `Surface\Contracts\Drawing\DrawingSurface` queued before `stage()` (design `designs/drawing-surface.md` in venusian/topside). Every surface is given the native handle of the window's `GdkSurface` on the running backend: `GdkMacosSurface::getNativeWindow()` (`COCOA_WINDOW`), `GdkX11Surface::getXid()` with `GdkX11Display::getXdisplay()`, `GdkWaylandSurface::getWlSurface()` with `GdkWaylandDisplay::getWlDisplay()`. GTK lends no memory and has no creation switch for a named API, so a named one is refused before a window is made. Size: the `GdkSurface` width and height × `getScale()`; until the window is mapped GDK reports 0 on macOS and 1 x 1 on X11, and the bridge's `commit()` reshapes the surface when the real size arrives. `open()` refuses while a surface is queued. Requires `venusian-surface/drawing`. [testing](/runbooks/testing.md)

## 2026-12-09
* **Creation**: bundle seeded for the connection phase of 0.11 — [overview](/overview.md), [connecting](/connecting.md), [testing](/runbooks/testing.md). `GTKWindowBridge` over `GTKWindowingAPI`; 7 passed on Homebrew PHP 8.4 ZTS.
