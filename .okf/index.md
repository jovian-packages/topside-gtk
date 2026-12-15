---
okf_version: "0.2"
---

# jovian/topside-gtk

GTK4 for `venusian/topside` 0.11: a UI toolkit. This phase: the library is brought online and taken offline through one bridge; no window is opened yet.

Read this index first, open only concepts task needs. Every concept `status: draft` until human verifies.

# Concepts

* [Package](overview.md) - GTK4 connection for venusian/topside 0.11 — identity, requires, classes, container binding, logging.
* [Connecting](connecting.md) - bringOnline() and takeOffline(): what online means for GTK, the process-wide mark, the Dock icon on macOS, what is logged.

* [Input](input.md) - GTK's input driver: capture-phase controllers for keys and the pointer, text by input method on Linux and keyval on macOS.

# Runbooks

* [Testing](runbooks/testing.md) - the unit suite against the real library, a throwaway composer file with path repositories, Pest on ZTS.

# Log

* [log.md](log.md)
