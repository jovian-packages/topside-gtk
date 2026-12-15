---
type: Package
title: jovian/topside-gtk
description: GTK4 connection for venusian/topside 0.11 — identity, requires, classes, container binding, logging.
resource: composer.json
tags: [gtk, gtk4, toolkit, package]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-09T22:25:00Z }
sources:
  - id: composer
    resource: composer.json
    title: Package manifest
  - id: bridge
    resource: src/Windowing/GTKWindowBridge.php
    title: GTKWindowBridge
  - id: api
    resource: src/Windowing/GTKWindowingAPI.php
    title: GTKWindowingAPI
  - id: provider
    resource: src/Providers/GTKServiceProvider.php
    title: GTKServiceProvider
---

# Identity

| Field | Value |
|---|---|
| Composer | `jovian/topside-gtk` **0.11.6**, alias `dev-main` → `0.11.x-dev` |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `Jovian\UIToolkits\GTK\` → `src/` |
| Provider | `Providers\GTKServiceProvider` (`extra.venusian.providers`) |
| Container | `GTKWindowBridge` singleton (`window-bridge:gtk`), `GTKToolkitBridge` singleton (`toolkit-bridge:gtk`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `ext-gtk` ^0.11.3 | the GTK bindings every call in `GTKWindowingAPI` goes to |
| `venusian-surface/contracts` ^0.11.6 | a `venusian/topside` component: the windowing and drawing contracts, value objects and states |
| `venusian-surface/drawing` ^0.11.6 | a `venusian/topside` component: `PixelSurface`, `ShaderSurface` |
| `venusian-surface/toolkits` ^0.11.6 | a `venusian/topside` component: `ToolkitAPI`, `ToolkitLibraryConnectionBridge`, `Kit`, `ToolkitMailbox` |
| `venusian-surface/windowing` ^0.11.6 | a `venusian/topside` component: the base classes the bridge, its API, its windows and any sleeper extend |
| `venusian-voyager/contracts` ^0.11.2 | a `venusian/framework` component: `FrameworkCore`, `LoopResource` |
| `venusian-voyager/nuts-and-bolts` ^0.11.2 | a `venusian/framework` component: `ServiceProvider`, `device_os_family()` |

The `venusian-surface/*` floor is 0.11.6: the components published before it hold other classes under the same names.

# Classes

| Class | Role |
|---|---|
| `Windowing\GTKWindowBridge` | extends `Surface\Windowing\WindowingLibraryConnectionBridge`; `bringOnline()` / `takeOffline()` |
| `Windowing\GTKWindowingAPI` | extends `Surface\Windowing\WindowingAPI`; the only class that calls GTK |
| `Toolkits\GTKToolkitBridge` | extends `Surface\Toolkits\ToolkitLibraryConnectionBridge`; alias `toolkit-bridge:gtk` |
| `Toolkits\GTKToolkitAPI` | extends `Surface\Toolkits\ToolkitAPI`; native toolkit calls separate from windowing |
| `Providers\GTKServiceProvider` | merges and publishes the config, binds the bridges |
| `Exceptions\GTKWindowingException` | `noDisplay()` factory; the bridge does not throw it |
| `Actions\macOS\RemoveDockIcon` | takes the process out of the Dock on a Mac with ext-appkit loaded |
| `Drawing\PicturePixels` | shows a painter's pixels as a memory texture on a `GtkPicture`, for the canvas and a window staged for a pixel surface; on GTK 4.16 and newer each texture is built over the last with the changed rectangles as its update region |
| `Windowing\GTKWindow` | a window staged for a pixel surface holds a `GtkPicture` as its child, is measured by it, states `ARGB8888` and answers `OutputsPixels::output()` through `PicturePixels` |

`GTKWindowingAPI`:[^api]

| Method | Does |
|---|---|
| `checkInit()` | `gtk_init_check()` |

# Container

`GTKServiceProvider::register()` → `registerSingleton(GTKWindowBridge::class, ...)`, `alias(GTKWindowBridge::class, 'window-bridge:gtk')`.[^provider] `app('window-bridge:gtk')` → the bridge, built with the application.

# Config

`config/gtk.php` is an empty array, merged under `windowing.libraries.gtk` and `ui-toolkits.libraries.gtk`: GTK takes nothing to come online. Publish tag `surface-config`.

# Errors

The bridge throws nothing of its own: `bringOnline()` and `takeOffline()` answer `bool`.[^bridge] A `false` is logged as a warning through the application's `log` service; what each one carries: [connecting](/connecting.md).

# Related

* [connecting](/connecting.md) · [testing](/runbooks/testing.md)

[^composer]: Package manifest
[^bridge]: GTKWindowBridge
[^api]: GTKWindowingAPI
[^provider]: GTKServiceProvider
