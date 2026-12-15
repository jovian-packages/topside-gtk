---
type: Module
title: Input
description: GTK's input driver for topside's Input component — capture-phase event controllers for keys on the window and the pointer on its content, text from an input method context on Linux and from a press's keyval on macOS; GTK reads no game controllers.
resource: src/Input/GTKInput.php
tags: [gtk, input, keyboard, mouse]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T01:00:00Z }
sources:
  - id: driver
    resource: src/Input/GTKInput.php
    title: GTKInput
  - id: window
    resource: src/Windowing/GTKWindow.php
    title: GTKWindow
  - id: test
    resource: tests/Feature/GTKInputTest.php
    title: GTKInputTest
---

# The driver

`GTKInput` implements topside's `WatchesKeyboards` and `WatchesPointers`; GTK reads no game controllers, so an application on GTK names another driver for them. The provider adds it to `Surface\Input\InputManager` as `gtk`, made with the container's `GTKWindowBridge`.[^driver]

# How events are seen

Every controller runs in the capture phase, so it sees an event before any widget, and none claims one.[^driver]

- **Keys.** A `GtkEventControllerKey` on the window (`GTKWindow::gtkWindow()`). GTK's keycode is the platform's: macOS's key code there (`gdkmacosdisplay-translate.c:349`), the X key code, the kernel's code plus 8, on X11 and Wayland (`gdkseat-wayland.c:1443`). Modifiers are `GDK_SHIFT_MASK`, `GDK_CONTROL_MASK`, `GDK_ALT_MASK` and `GDK_META_MASK | GDK_SUPER_MASK`.
- **GTK's null key on macOS.** When text arrives outside a key it is handling, GTK queues a press with keyval `GDK_KEY_VoidSymbol` and keycode 0, for its input method to commit that text again (`gdkmacossurface.c:798-823`, `gtkimcontextquartz.c:190-194`). It is no key and is passed over.
- **The pointer.** A motion controller, a scroll controller over both axes, and a click gesture on every button, on the window's content (`GTKWindow::content()`: a staged surface's picture, or the window's child), so positions start at the content's corner and not at the title bar GTK draws. Each button has a click gesture of its own (X's numbers: 1 left, 2 middle, 3 right, 8 back, 9 forward), since one gesture follows one button and a second button pressed during it ends it with no release (`gtkgesturesingle.c:211-214`); a gesture cancelled, by a widget claiming it or a grab ending, lets its button go. The content is read as the pointer is watched: a window whose child is replaced later is unwatched and watched again to follow it. GTK's scroll dy is down, so it is negated; a wheel is notches, a touchpad (`GdkScrollUnit::SURFACE`) points.

# Text

- **On Linux** a `GtkIMMulticontext`, made when text entry turns on with the window as its client, is handed each press; its `commit` signal is the text. It is focused in and out as the window gains and loses the keyboard.
- **On macOS** a press's own keyval is the text, through `gdk_keyval_to_unicode()`, as GTK's keymap translated it for the layout in use; a press with Control or Command is a shortcut and types nothing. GTK's Quartz input context works through GTK's own text widgets' handling of a key, which a controller watching the window does not repeat: driven this way its commits came a key late (measured). So dead keys do not compose on macOS GTK, and a change an input method's candidate window makes with the mouse is not seen.

# Tested

`GTKInputTest` stages one window and emits the controllers' own signals: a key press and release, a commit on Linux, the macOS null key, a motion and a scroll; a click's button exists only inside a real press, so clicks are checked with real input. A refusal opens none. 2 passed on the Mac, gamingpc (X11) and fnk (Wayland), 2026-12-14. Real keys, typing, a click and the wheel were checked on a staged window on all three with Quartz events, xdotool and a uinput device.[^test]

[^driver]: GTKInput
[^window]: GTKWindow
[^test]: GTKInputTest
