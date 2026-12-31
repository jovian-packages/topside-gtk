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

Get Angel's go-ahead before opening windows on the Mac. Run each file once, individually. CI runs the unit and feature ones, not `tests/Desktop`.

```bash
for file in tests/Unit/GTKCommitTest.php tests/Unit/GTKWindowTest.php tests/Unit/GTKWindowOpenTest.php tests/Feature/*Test.php tests/Desktop/*Test.php; do
    php -d memory_limit=128M vendor/bin/pest --ci --fail-on-skipped "$file" || break
done
```

The widget file plays a muted clip and generated audio through GTK's media module when present. It always exercises the Topside player path using [ClipPlayer](../../tests/Fixtures/ClipPlayer.php) and ext-gstreamer. The fixture decodes real frames and sends audio to a silent sink. Without the GTK module the test also checks the error delivered when no player is configured.

Discard the workbench after testing.

# CI

[tests.yml](../../.github/workflows/tests.yml) has three jobs, each running PHP 8.4, 8.5 and 8.6 in NTS and ZTS. Each verifies the native modules before Composer, and runs every PHP and every file even after one fails. Skipped tests fail CI.

| Job | Script | PHP | Extensions |
|---|---|---|---|
| Sequoia | [cells.sh](../../.github/scripts/cells.sh) | Homebrew, and `shivammathur/php` for ZTS | gtk, gstreamer, posi, kqueue and appkit, built by PIE 1.6 or later from their releases |
| Noble Arm64, Noble x86 | [linux-cells.sh](../../.github/scripts/linux-cells.sh), in an `ubuntu:noble` container | packages.sury.org, and the php-io-extensions apt repository for ZTS | gtk, gstreamer, posi and epoll from the php-io-extensions apt repository |

Noble checks GTK's actual media backend under Xvfb, and gives each test file a fresh D-Bus session and display. Homebrew's GTK has no media module, so Sequoia plays through the Topside player alone. Sequoia runs on the runner `RUNNER_MACOS_15` names, else on GitHub's `macos-15`, where pull requests always run.

On a push to main, the workflow first looks for a successful default-branch push of this workflow at the exact commit. An inconclusive lookup runs fresh tests. Manual runs and pull requests run all tests. Tags do not start this workflow.
