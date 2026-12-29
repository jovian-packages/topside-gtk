<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use Closure;
use GtkEventControllerKey;
use GtkPropagationPhase;
use GtkWidget;
use GtkWindow;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;

/**
 * A column that holds a view, in a window over another that takes no input while it is open.
 */
final class GTKDialog implements NativeDialog
{
    private readonly GtkWindow $window;

    /**
     * @param Closure(TKPrimitive, Closure(ButtonRole): bool): bool $pressIn presses the first button of a role in a view, and answers whether there was one
     */
    public function __construct(
        GtkWindow $over,
        private readonly TKColumn $content,
        private readonly GtkWidget $widget,
        private readonly Closure $pressIn,
    ) {
        $this->window = GtkWindow::new();
        $this->window->setTransientFor($over);
        $this->window->setModal(true);
        $this->window->setTitle($over->getTitle() ?? '');
        g_object_set_property($this->window, 'resizable', false);
        $this->window->setChild($this->widget);

        // The view decides when it closes: Escape and the window's own close button press its cancel button, and
        // Return its default one, also from a widget that would take Return for itself, as a radio button does.
        // A field posts its text first and then presses it by itself. The numbers are GDK's, from gdkkeysyms.h.
        $keys = GtkEventControllerKey::new();
        $keys->setPropagationPhase(GtkPropagationPhase::CAPTURE);
        g_signal_connect($keys, 'key-pressed', fn (GtkEventControllerKey $from, int $keyval): bool => match ($keyval) {
            0xff0d, 0xff8d => !in_array($this->window->getFocus()?->typeName(), ['GtkText', 'GtkTextView', 'GtkButton'], true) && $this->press(static fn (ButtonRole $role): bool => $role->isDefault()),
            0xff1b => $this->escape(),
            default => false,
        });
        $this->window->addController($keys);
        g_signal_connect($this->window, 'close-request', function (): bool {
            $this->escape();

            return true;
        });
    }

    public function window(): GtkWindow
    {
        return $this->window;
    }

    public function show(?TKPrimitive $focus): void
    {
        $native = $focus?->native();

        if ($native instanceof GtkWidget) {
            $native->grabFocus();
        }

        $this->window->present();

        // GTK gives the keyboard to the first widget that takes it, which can be the cancel button: Return is then
        // that button's, and is to be the default one's until the person moves to another.
        if (is_null($native) && $this->window->getFocus()?->typeName() === 'GtkButton') {
            $this->window->setFocus(null);
        }
    }

    /**
     * A window that cannot be resized by hand has the size its content asks for, always.
     */
    public function fit(): void {}

    public function close(): void
    {
        $this->window->setDefaultWidget(null);
        $this->window->setChild(null);
        $this->window->destroy();
    }

    private function escape(): bool
    {
        return $this->press(static fn (ButtonRole $role): bool => $role->isCancel());
    }

    /**
     * @param Closure(ButtonRole): bool $wanted
     */
    private function press(Closure $wanted): bool
    {
        return ($this->pressIn)($this->content, $wanted);
    }
}
