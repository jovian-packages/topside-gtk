<?php

namespace Jovian\UIToolkits\GTK\Windowing;

use GtkBox;
use WeakMap;
use GtkWidget;
use GtkWindow;
use GtkOrientation;

/**
 * What a toolkit window holds: its menu bar at the top and its content filling the rest.
 *
 * A GtkWindow has one child, so the bar and the content share a vertical box, made the first
 * time either is shown in the window.
 */
class GTKWindowFrame
{
    /** @var WeakMap<GtkWindow, self>|null */
    private static ?WeakMap $frames = null;

    private GtkBox $box;

    private ?GtkWidget $menuBar = null;

    private ?GtkWidget $content = null;

    private function __construct(GtkWindow $window)
    {
        $this->box = GtkBox::new(GtkOrientation::VERTICAL, 0);
        $window->setChild($this->box);
    }

    public static function of(GtkWindow $window): self
    {
        self::$frames ??= new WeakMap();

        return self::$frames[$window] ??= new self($window);
    }

    public function showMenuBar(GtkWidget $menuBar): void
    {
        if ($this->menuBar !== $menuBar) {
            if (!is_null($this->menuBar)) {
                $this->box->remove($this->menuBar);
            }

            $this->menuBar = $menuBar;
            $this->box->prepend($menuBar);
        }
    }

    public function removeMenuBar(GtkWidget $menuBar): void
    {
        if ($this->menuBar === $menuBar) {
            $this->box->remove($menuBar);
            $this->menuBar = null;
        }
    }

    public function showContent(GtkWidget $content): void
    {
        if ($this->content !== $content) {
            if (!is_null($this->content)) {
                $this->box->remove($this->content);
            }

            $this->content = $content;
            $content->setHexpand(true);
            $content->setVexpand(true);
            $this->box->append($content);
        }
    }

    public function removeContent(GtkWidget $content): void
    {
        if ($this->content === $content) {
            $this->box->remove($content);
            $this->content = null;
        }
    }
}
