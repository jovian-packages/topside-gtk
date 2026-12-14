---
type: Guide
title: Bringing GTK online
description: bringOnline() and takeOffline() on GTKWindowBridge — what online means for GTK, the process-wide mark, the Dock icon on macOS, what is logged.
tags: [gtk, online, offline, dock, logging]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-09T22:25:00Z }
sources:
  - id: bridge
    resource: src/Windowing/GTKWindowBridge.php
    title: GTKWindowBridge
  - id: api
    resource: src/Windowing/GTKWindowingAPI.php
    title: GTKWindowingAPI
  - id: tests
    resource: tests/Unit/GTKWindowBridgeTest.php
    title: bridge tests
  - id: dock
    resource: src/Actions/macOS/RemoveDockIcon.php
    title: RemoveDockIcon
---

# Online

`bringOnline()`:[^bridge]

1. Already online in this process → `true`, nothing called.
2. `checkInit()` → `gtk_init_check()`.[^api] `true` → online.
3. `false` → a warning: GTK could not be initialized, which is what it answers when no display can be opened.

# Offline

GTK has no call that undoes `gtk_init_check()`: the library stays initialized for the life of the process.

`takeOffline()`:[^bridge] when `allWindowsClosed()` answers yes, the online mark is cleared, `RemoveDockIcon` runs, `true`. Otherwise `false` and a warning.

`allWindowsClosed()` answers yes: the package opens no window and keeps no list of them.

Online again: `gtk_init_check()` answers `true` on an initialized library, so `bringOnline()` is `true`.[^tests]

# One mark for the process

GTK is started once for the whole process. Whether it is online is kept by `WindowingLibraryConnectionBridge`, once per bridge class: `occupied()` reads it, `occupy()` writes it. Two `GTKWindowBridge` objects give the same answer, and the second one's `bringOnline()` calls nothing.[^tests]

# Dock icon on macOS

`gtk_init_check()` makes the process a Dock application on macOS (watched through `lsappinfo`: `Foreground` straight after it, Darwin 24.4).

`takeOffline()` removes the icon through `RemoveDockIcon`.[^dock] `bringOnline()` has no call that puts it back.

`RemoveDockIcon::run()` acts only when `device_os_family()` is `mac` and the appkit extension is loaded: it sets the shared `NSApplication` to the `PROHIBITED` activation policy and answers whether it reads back. Anywhere else it does nothing and answers `false`. The package does not require ext-appkit.[^dock]

# Logged

`logFailure()` on the base class: a `warning` through `app('log')`, when the application has one.[^bridge]

| Call | When it answers `false` | Context |
|---|---|---|
| `bringOnline()` | `gtk_init_check()` answered `false` | — |
| `takeOffline()` | a window is still open | — |

# Related

* [overview](/overview.md)

[^bridge]: GTKWindowBridge
[^api]: GTKWindowingAPI
[^tests]: bridge tests
[^dock]: RemoveDockIcon
