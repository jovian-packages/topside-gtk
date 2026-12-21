---
okf_version: "0.2"
---

# jovian/topside-gtk

GTK4 for `venusian/topside` 0.12: a UI toolkit. The window bridge opens widget windows or stages drawing surfaces. The toolkit bridge builds native controls, menus and media widgets.

Read this index first, open only concepts task needs. Every concept `status: draft` until human verifies.

# Concepts

* [Package](overview.md) - GTK4 connection for venusian/topside 0.12 — identity, requires, classes, container binding, logging.
* [Connecting](connecting.md) - bringOnline() and takeOffline(): what online means for GTK, the process-wide mark, the Dock icon on macOS, what is logged.

* [Input](input.md) - GTK's input driver: capture-phase controllers for keys and the pointer, text by input method on Linux and keyval on macOS.

# Runbooks

* [Testing](runbooks/testing.md) - native dependencies, window-free checks, isolated windows and playback with both media backends.

# Log

* [log.md](log.md)
