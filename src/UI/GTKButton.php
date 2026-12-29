<?php

namespace Jovian\UIToolkits\GTK\UI;

use GtkWindow;
use GtkBox;
use GtkAlign;
use GtkImage;
use GtkLabel;
use GtkOrientation;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Jovian\UIToolkits\GTK\Toolkits\GTKToolkitAPI;

/**
 * A GtkButton whose child is a row of the button's own: its icon, when it has one, beside its
 * label. A borderless or link button drops GTK's frame, background and padding, so it is its
 * label and icon alone over whatever its style gives it.
 */
class GTKButton extends TKButton
{
    protected \GtkButton $widget;

    protected GtkBox $content;

    protected GtkLabel $text;

    protected ?GtkImage $image = null;

    /** The CSS class that draws the style in force, while it is not GTK's own push button. */
    protected ?string $styleClass = null;

    public function native(): \GtkButton
    {
        return $this->widget;
    }

    /** The label inside the button, which the button's text alignment is set on. */
    public function textWidget(): GtkLabel
    {
        return $this->text;
    }

    /** The row inside the button, which is placed at the side the button's text is aligned to. */
    public function contentWidget(): GtkBox
    {
        return $this->content;
    }

    protected function bootstrapNative(): void
    {
        $this->widget = \GtkButton::new();
        $this->content = GtkBox::new(GtkOrientation::HORIZONTAL, 6);
        $this->content->setHalign(GtkAlign::CENTER);
        $this->text = GtkLabel::new($this->label);
        $this->text->setVisible($this->label !== '');
        $this->content->append($this->text);
        $this->widget->setChild($this->content);

        g_signal_connect($this->widget, 'notify::root', function (): void {
            $this->beDefault();
        });

        g_signal_connect($this->widget, 'clicked', function (): void {
            $this->clicked();
        });
    }

    protected function applyLabel(string $label): void
    {
        $this->text->setText($label);
        $this->text->setVisible($label !== '');
    }

    protected function applyButtonStyle(ButtonStyle $style): void
    {
        if (!is_null($this->styleClass)) {
            $this->widget->removeCssClass($this->styleClass);
            $this->styleClass = null;
        }
        $this->widget->removeCssClass('flat');
        $this->widget->removeCssClass('circular');

        $api = $this->kit->api();
        if ($style === ButtonStyle::HELP) {
            $this->widget->addCssClass('circular');
        } elseif ($style !== ButtonStyle::PUSH && $api instanceof GTKToolkitAPI) {
            $this->widget->addCssClass('flat');
            $this->styleClass = $api->cssClass('padding: 0; min-height: 0; min-width: 0; border: none; box-shadow: none; outline-offset: 2px;');
            $this->widget->addCssClass($this->styleClass);
        }
    }

    protected function applyIcon(?string $symbol, ?string $file, IconPosition $position): void
    {
        if (!is_null($this->image)) {
            $this->content->remove($this->image);
            $this->image = null;
        }

        if (!is_null($file) || !is_null($symbol)) {
            $this->image = GtkImage::newFromIconName(is_null($file) ? $symbol : null);
            if (!is_null($file)) {
                $this->image->setFromFile($file);
            }
            $this->image->setPixelSize(16);

            // GTK_ORIENTATION_VERTICAL is 1.
            g_object_set_property($this->content, 'orientation', $position === IconPosition::ABOVE ? 1 : 0);
            $this->content->setSpacing($position === IconPosition::ABOVE ? 2 : 6);

            if ($position === IconPosition::TRAILING) {
                $this->content->append($this->image);
            } else {
                $this->content->prepend($this->image);
            }
        }
    }

    /**
     * Return presses the default button of a window, wherever the keyboard is in it; the window is told of it
     * once the button is in one. Escape is heard by the dialog the button is in.
     */
    protected function applyRole(ButtonRole $role): void
    {
        $role->isDefault() ? $this->widget->addCssClass('suggested-action') : $this->widget->removeCssClass('suggested-action');
        $this->beDefault();
    }

    private function beDefault(): void
    {
        $window = $this->widget->getRoot();

        if (!$window instanceof GtkWindow) {
            return;
        }

        if ($this->role->isDefault()) {
            $window->setDefaultWidget($this->widget);
        } elseif ($window->getDefaultWidget() === $this->widget) {
            $window->setDefaultWidget(null);
        }
    }

    protected function applyVisible(bool $visible): void
    {
        $this->widget->setVisible($visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function destroyNative(): void
    {
        $this->widget->hide();
    }
}
