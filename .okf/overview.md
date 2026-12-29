---
type: Package
title: jovian/topside-gtk
description: GTK4 connection for venusian/topside 0.12 — identity, requires, classes, container binding, logging.
resource: composer.json
tags: [gtk, gtk4, toolkit, package]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-24T16:00:00Z }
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
| Composer | `jovian/topside-gtk` **0.12.2**, alias `dev-main` → `0.12.x-dev` |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `Jovian\UIToolkits\GTK\` → `src/` |
| Provider | `Providers\GTKServiceProvider` (`extra.venusian.providers`) |
| Container | `GTKWindowBridge` singleton (`window-bridge:gtk`), `GTKToolkitBridge` singleton (`toolkit-bridge:gtk`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `ext-gtk` ^0.12.1 | the GTK bindings every call in `GTKWindowingAPI` goes to |
| `ext-mbstring` | Unicode text from key events |
| `venusian-surface/input` ^0.12.0 | input driver registration and input events |
| `venusian-surface/contracts` ^0.12.0 | a `venusian/topside` component: the windowing and drawing contracts, value objects and states |
| `venusian-surface/drawing` ^0.12.0 | a `venusian/topside` component: `PixelSurface`, `ShaderSurface` |
| `venusian-surface/media` ^0.12.0 | a `venusian/topside` component: `Player`, `MediaPlayerManager` |
| `venusian-surface/toolkits` ^0.12.0 | a `venusian/topside` component: `ToolkitAPI`, `ToolkitLibraryConnectionBridge`, `Kit`, `ToolkitMailbox` |
| `venusian-surface/windowing` ^0.12.0 | a `venusian/topside` component: the base classes the bridge, its API, its windows and any sleeper extend |
| `venusian-voyager/contracts` ^0.12.0 | a `venusian/framework` component: `FrameworkCore`, `LoopResource` |
| `venusian-voyager/nuts-and-bolts` ^0.12.0 | a `venusian/framework` component: `ServiceProvider`, `device_os_family()` |

The `venusian-surface/*` and `venusian-voyager/*` floor is 0.12.0, the line this package is promoted with.

# Classes

| Class | Role |
|---|---|
| `Windowing\GTKWindowBridge` | extends `Surface\Windowing\WindowingLibraryConnectionBridge`; `bringOnline()` / `takeOffline()` |
| `Windowing\GTKWindowingAPI` | extends `Surface\Windowing\WindowingAPI`; windowing and main-context calls |
| `Toolkits\GTKToolkitBridge` | extends `Surface\Toolkits\ToolkitLibraryConnectionBridge`; alias `toolkit-bridge:gtk` |
| `Toolkits\GTKToolkitAPI` | extends `Surface\Toolkits\ToolkitAPI`; native toolkit calls separate from windowing |
| `UI\Concerns\HearsPeople` | what a person does on a canvas's widget, through event controllers: pointer, wheel, keys, focus; its cursor and tooltip follow the area the pointer is in |
| `Input\FocusFollower` | tells a canvas and a text input of the focus as a person thinks of it: a menu that is open does not take it |
| `Input\EditingKeys` | the editing command a key gives, as GTK's text widgets have it |
| `Menus\Concerns\BuildsMenus`, `Menus\GTKContextMenu` | a menu as GTK's model and its actions, shared by the bar and by a menu at a point of a widget |
| `Menus\Accelerator`, `Menus\EditingAction` | a shortcut as GTK writes it; what a standard Edit item runs on what has the keyboard |
| `Toolkits\GTKDialog` | a column that holds a view, in a modal window over another; Escape and its close button press the cancel button |
| `Toolkits\GTKFileDrops` | a `GtkDropTarget` on the widget of each primitive that accepts files; GTK finds the innermost, and does not count a drag's files before they are dropped |
| `Toolkits\GTKAppearance` | light, dark or the GNOME desktop's choice, for every window at once: GTK draws an application from one theme |
| `Toolkits\GTKClipboard`, `Toolkits\GTKTrash` | text on the display's clipboard, reading turning GTK's loop for up to a second while the program that holds it answers; files to the trash through GIO |
| `Toolkits\WidgetHolder`, `Toolkits\HeldSize` | a box with a `GtkCustomLayout` that stands for a widget with an aspect ratio or a most size among its parent's children, and the lengths it answers GTK with: a height for a width, inside the pass that lays the page out |
| `UI\Concerns\HoldsChildren` | how every container has its children's widgets, each its own or its holder, and swaps one for the other in place |
| `Providers\GTKServiceProvider` | merges and publishes the config, binds the bridges |
| `Exceptions\GTKWindowingException` | `noDisplay()` factory; the bridge does not throw it |
| `Actions\macOS\RemoveDockIcon` | takes the process out of the Dock on a Mac with ext-appkit loaded |
| `Drawing\PicturePixels` | shows a painter's pixels as a memory texture on a `GtkPicture`, for the canvas and a window staged for a pixel surface; on GTK 4.16 and newer each texture is built over the last with the changed rectangles as its update region |
| `UI\GTKVideo` | a `GtkVideo`, with GTK's controls, or a `GtkPicture` of the stream without; laid over an empty box that holds it at 320 by 180 until its style or container gives it a size |
| `UI\GTKAudio` | a `GtkMediaControls`, hidden without controls |
| `UI\Concerns\PlaysWithMediaFile` | what the two share: a `GtkMediaFile` for each source. A stream is muted before it is given its volume, GTK's controls putting a muted stream's volume at 0. |
| `UI\GTKPlayerVideo`, `UI\GTKPlayerAudio` | the same widgets played by the driver `config.media.player` names, with a row of the package's own controls: GTK's take only a stream of GTK's. The pictures go through `PicturePixels` |
| `UI\Concerns\PlaysWithMediaPlayer` | what those two share: a `Surface\Media\Player` of their own, turned every 16 ms from a GLib timer while it plays, and for a second after it was last asked for or showed something. Its mail goes to the widget, not the application |
| `Windowing\GTKWindow` | a window staged for a pixel surface holds a `GtkPicture` as its child, is measured by it, states `ARGB8888` and answers `OutputsPixels::output()` through `PicturePixels` |

`GTKWindowingAPI`:[^api]

| Method | Does |
|---|---|
| `checkInit()` | `gtk_init_check()` |

# Container

`GTKServiceProvider::register()` → `registerSingleton(GTKWindowBridge::class, ...)`, `alias(GTKWindowBridge::class, 'window-bridge:gtk')`.[^provider] `app('window-bridge:gtk')` → the bridge, built with the application.

# Config

`config/gtk.php` is merged under `windowing.libraries.gtk` and `ui-toolkits.libraries.gtk`. `color_scheme`: `auto`, `light` or `dark`. `media` (`GTK_MEDIA_LIBRARY`; `GTK_MEDIA` is a variable GTK reads itself): `gtk` plays the media widgets with GTK's media module, `player` with the driver `config.media.player` names, `auto` with GTK's where it has one and the player where it does not (Homebrew's GTK has none). `GTKToolkitBridge::primitiveFor()` chooses when a widget is asked for, since GTK has to be initialised to say. Publish tag `surface-config`.

# Errors

The bridge throws nothing of its own: `bringOnline()` and `takeOffline()` answer `bool`.[^bridge] A `false` is logged as a warning through the application's `log` service; what each one carries: [connecting](connecting.md).

# Related

* [connecting](connecting.md) · [testing](runbooks/testing.md)

[^composer]: Package manifest
[^bridge]: GTKWindowBridge
[^api]: GTKWindowingAPI
[^provider]: GTKServiceProvider
