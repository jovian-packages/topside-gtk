---
type: Runbook
title: Testing
description: Verify GTK windowing, widgets, input and native playback in separate PHP processes.
tags: [testing, pest, gtk]
status: draft
generated: { by: codex, at: 2026-12-21T18:41:54+00:00 }
---

# Setup

Use a graphical session even for window-free checks. Load mbstring, gtk, gstreamer and posi. Use the 0.12 extension line with epoll on Linux or kqueue on macOS. On macOS use Homebrew GStreamer so it shares GTK's GLib. Optional AppKit enables native overlay and Dock checks.

From the package root, use a fresh workbench for each PHP version.

```bash
workbench="$(mktemp -d)"
cp -R composer.json src config tests "$workbench/"
cd "$workbench"
composer update --prefer-stable --no-interaction --no-progress
composer check-platform-reqs
```

# Window-free checks

Each PHP process has its own GTK initialization and application registration.

```bash
for name in GTKWindowingAPI GTKWindowBridge GTKMenuBar GTKSleeper; do
    php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped "tests/Unit/${name}Test.php" || break
done
```

# Window checks

Get Angel's go-ahead before opening windows on the Mac. Run each file once, individually. Three unit files and five feature files open windows.

```bash
for file in tests/Unit/GTKCommitTest.php tests/Unit/GTKWindowTest.php tests/Unit/GTKWindowOpenTest.php tests/Feature/*Test.php; do
    php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped "$file" || break
done
```

The widget file plays a muted clip and generated audio through GTK's media module when present. It always exercises the Topside player path using [ClipPlayer](../../tests/Fixtures/ClipPlayer.php) and ext-gstreamer. The fixture decodes real frames and sends audio to a silent sink. Without the GTK module the test also checks the error delivered when no player is configured.

Discard the workbench after testing.

# CI

[tests.yml](../../.github/workflows/tests.yml) runs PHP 8.4, 8.5 and 8.6 on Ubuntu 24.04. Each job verifies the four native modules before Composer, then checks GTK's actual media backend under Xvfb. Each test file runs with a fresh D-Bus session and display. Skipped tests fail CI.

On a push to main, each job looks for a successful default-branch push of this workflow at the exact commit. An inconclusive lookup runs fresh tests. Manual runs and pull requests run all tests. Tags do not start this workflow.
