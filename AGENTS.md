# Agent guidance — jovian/topside-gtk

1. Read [the knowledge index](.okf/index.md) and the relevant Topside contracts. Keep the window and toolkit bridges separate. The input driver must share the registered window bridge.
2. Keep sibling Jovian packages out of production, tests and CI. Use native extension bindings and the Surface and Voyager components. Preserve both GTK media and the configured Topside player path.
3. Preserve the distinction between opening a widget window and staging a drawing surface. Respect GTK's process-wide initialization, GLib descriptor watches, surface attachment and native resource lifetimes.
4. Follow [the testing runbook](.okf/runbooks/testing.md) in a disposable copy. Run each window file alone, once. Get Angel's go-ahead before opening windows on the Mac. Keep media tests muted. Use actual widget state and events without machine-specific assumptions or performance thresholds.
5. Keep three Ubuntu jobs. Verify the native extensions and GTK media backend. Preserve Xvfb and isolated session buses, exact-commit release checks, tag exclusion and cancellation of superseded runs.
6. Keep the README and knowledge notes aligned with changes. Review SECURITY.md when handling of input, media or native memory changes.
