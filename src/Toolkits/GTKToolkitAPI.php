<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use Closure;
use GdkDisplay;
use GtkAboutDialog;
use GtkAlertDialog;
use GtkAlign;
use GtkCssProvider;
use GtkFileDialog;
use GtkGestureClick;
use GtkJustification;
use GtkLabel;
use GtkOverflow;
use GtkRevealer;
use GtkRevealerTransitionType;
use GtkUriLauncher;
use GtkWidget;
use GtkWindow;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowFrame;
use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\FontWeight;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\TKTransition;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class GTKToolkitAPI extends ToolkitAPI
{
    protected ?GtkCssProvider $cssProvider = null;

    /** @var array<string, string> className => CSS rule body */
    protected array $cssRules = [];

    /** @var array<string, string> primitive uuid => current CSS class */
    protected array $appliedClasses = [];

    /** @var array<string, GtkGestureClick> */
    protected array $clickWatchers = [];

    /** @var array<string, GtkRevealer> */
    protected array $revealers = [];

    public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();
        $nativeWidget = $content->native();

        if ($nativeWindow instanceof GtkWindow && $nativeWidget instanceof GtkWidget) {
            GTKWindowFrame::of($nativeWindow)->showContent($nativeWidget);
        }
    }

    public function unmountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();

        $nativeWidget = $content->native();

        if ($nativeWindow instanceof GtkWindow && $nativeWidget instanceof GtkWidget) {
            GTKWindowFrame::of($nativeWindow)->removeContent($nativeWidget);
        }
    }

    public function applyStyle(TKPrimitive $primitive, Style $style, Style $before): void
    {
        $widget = $primitive->native();
        if (!$widget instanceof GtkWidget) {
            return;
        }

        if ($style->fill !== $before->fill && !is_null($style->fill)) {
            $widget->setHexpand($style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL);
            $widget->setVexpand($style->fill === Fill::BOTH || $style->fill === Fill::VERTICAL);
        }

        if ($style->align !== $before->align && !is_null($style->align)) {
            if (!is_null($style->align->horizontal)) {
                $widget->setHalign($this->gtkAlign($style->align->horizontal));
            }
            if (!is_null($style->align->vertical)) {
                $widget->setValign($this->gtkAlign($style->align->vertical));
            }
        }

        if ($style->minSize !== $before->minSize && !is_null($style->minSize)) {
            $widget->setSizeRequest(
                $style->minSize->width > 0 ? $style->minSize->width : -1,
                $style->minSize->height > 0 ? $style->minSize->height : -1,
            );
        }

        if ($style->margin !== $before->margin && !is_null($style->margin)) {
            $m = $style->margin;
            $widget->setMarginTop($m->top);
            $widget->setMarginEnd($m->right);
            $widget->setMarginBottom($m->bottom);
            $widget->setMarginStart($m->left);
        }

        if ($style->clip !== $before->clip && !is_null($style->clip)) {
            $widget->setOverflow($style->clip ? GtkOverflow::HIDDEN : GtkOverflow::VISIBLE);
        }

        if ($widget instanceof GtkLabel) {
            if ($style->textAlign !== $before->textAlign && !is_null($style->textAlign)) {
                $widget->setXalign(match ($style->textAlign) {
                    TextAlign::LEFT => 0.0,
                    TextAlign::CENTER => 0.5,
                    TextAlign::RIGHT => 1.0,
                });
                $widget->setJustify(match ($style->textAlign) {
                    TextAlign::LEFT => GtkJustification::LEFT,
                    TextAlign::CENTER => GtkJustification::CENTER,
                    TextAlign::RIGHT => GtkJustification::RIGHT,
                });
            }
            if ($style->wrap !== $before->wrap && !is_null($style->wrap)) {
                $widget->setWrap($style->wrap);
            }
        }

        if ($style->tooltip !== $before->tooltip) {
            $widget->setTooltipText($style->tooltip);
        }

        if ($style->cursor !== $before->cursor && !is_null($style->cursor)) {
            $widget->setCursorFromName($style->cursor === Cursor::POINTER ? 'pointer' : null);
        }

        $this->applyCssStyle($primitive->uuid(), $widget, $style);
    }

    public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void
    {
        $uuid = $primitive->uuid();
        $revealer = $this->revealers[$uuid] ?? null;
        if (is_null($revealer)) {
            $revealer = GtkRevealer::new();
            $this->revealers[$uuid] = $revealer;
        }

        $revealer->setTransitionType(match ($transition->kind) {
            TKTransition::FADE => GtkRevealerTransitionType::CROSSFADE,
            TKTransition::SLIDE_DOWN => GtkRevealerTransitionType::SLIDE_DOWN,
            TKTransition::MOVE_RIGHT => GtkRevealerTransitionType::SLIDE_LEFT,
        });
        $revealer->setTransitionDuration((int) round($transition->seconds * 1000));
        $revealer->setRevealChild($appearing);
    }

    public function endTransition(TKPrimitive $primitive, bool $appeared): void {}

    public function watchClicks(TKPrimitiveGroup $group, bool $watching): void
    {
        $widget = $group->native();
        if (!$widget instanceof GtkWidget) {
            return;
        }

        $uuid = $group->uuid();
        if (!$watching) {
            if (isset($this->clickWatchers[$uuid])) {
                $widget->removeController($this->clickWatchers[$uuid]);
                unset($this->clickWatchers[$uuid]);
            }

            return;
        }

        if (isset($this->clickWatchers[$uuid])) {
            return;
        }

        $gesture = GtkGestureClick::new();
        g_signal_connect($gesture, 'released', static function () use ($group): void {
            $group->containerClicked();
        });
        $widget->addController($gesture);
        $this->clickWatchers[$uuid] = $gesture;
    }

    public function openLink(string $url): bool
    {
        $launcher = GtkUriLauncher::new($url);
        $launcher->launch(null, null, null);

        return true;
    }

    public function showSaveDialog(MixedFunctionWindow $window, SaveRequest $request, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();
        if (!$nativeWindow instanceof GtkWindow) {
            $answered(null);

            return;
        }

        $dialog = GtkFileDialog::new();
        if ($request->name !== '') {
            $dialog->setInitialName($request->name);
        }
        if (!is_null($request->title)) {
            $dialog->setTitle($request->title);
        }

        $dialog->save($nativeWindow, null, static function ($source, $result) use ($dialog, $answered): void {
            try {
                $file = $dialog->saveFinish($result);
                $answered(!is_null($file) && method_exists($file, 'getPath') ? $file->getPath() : null);
            } catch (\Throwable) {
                $answered(null);
            }
        });
    }

    public function showAlertDialog(MixedFunctionWindow $window, Alert $alert, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();
        if (!$nativeWindow instanceof GtkWindow) {
            $answered($alert->cancel >= 0 ? $alert->cancel : $alert->default);

            return;
        }

        $dialog = GtkAlertDialog::new($alert->message);
        $dialog->setDetail($alert->detail);
        $dialog->setButtons($alert->buttons);
        $dialog->setDefaultButton($alert->default);
        if ($alert->cancel >= 0) {
            $dialog->setCancelButton($alert->cancel);
        }

        $dialog->choose($nativeWindow, null, static function ($source, $result) use ($dialog, $alert, $answered): void {
            try {
                $answered($dialog->chooseFinish($result));
            } catch (\Throwable) {
                $answered($alert->cancel >= 0 ? $alert->cancel : $alert->default);
            }
        });
    }

    public function showAboutPanel(MixedFunctionWindow $window, string $name, string $version): void
    {
        $nativeWindow = $window->nativeWindow();
        $about = GtkAboutDialog::new();
        $about->setProgramName($name);
        $about->setVersion($version);
        if ($nativeWindow instanceof GtkWindow) {
            $about->setTransientFor($nativeWindow);
        }
        $about->present();
    }

    private function applyCssStyle(string $uuid, GtkWidget $widget, Style $style): void
    {
        $decls = [];
        if (!is_null($style->padding)) {
            $p = $style->padding;
            $decls[] = "padding: {$p->top}px {$p->right}px {$p->bottom}px {$p->left}px;";
        }
        if (!is_null($style->background)) {
            $decls[] = 'background-color: '.$style->background->toCssRgba().';';
        }
        if (!is_null($style->cornerRadius)) {
            $cr = $style->cornerRadius;
            $decls[] = "border-radius: {$cr->topLeft}px {$cr->topRight}px {$cr->bottomRight}px {$cr->bottomLeft}px;";
        }
        if (!is_null($style->border)) {
            $decls[] = "border: {$style->border->width}px solid ".$style->border->color->toCssRgba().';';
        }
        if (!is_null($style->font)) {
            $w = match ($style->font->weight) {
                FontWeight::REGULAR => 400,
                FontWeight::MEDIUM => 500,
                FontWeight::SEMIBOLD => 600,
                FontWeight::BOLD => 700,
            };
            $decls[] = "font-size: {$style->font->size}pt; font-weight: {$w};";
        }
        if (!is_null($style->color)) {
            $decls[] = 'color: '.$style->color->toCssRgba().';';
        }

        if (isset($this->appliedClasses[$uuid])) {
            $widget->removeCssClass($this->appliedClasses[$uuid]);
            unset($this->appliedClasses[$uuid]);
        }

        if ($decls === []) {
            return;
        }

        $body = implode(' ', $decls);
        $className = 'ts-'.substr(sha1($body), 0, 10);

        if (!isset($this->cssRules[$className])) {
            $this->cssRules[$className] = ".{$className} { {$body} }";
            $this->reloadCss();
        }

        $widget->addCssClass($className);
        $this->appliedClasses[$uuid] = $className;
    }

    private function reloadCss(): void
    {
        if (is_null($this->cssProvider)) {
            $this->cssProvider = GtkCssProvider::new();
            $display = GdkDisplay::getDefault();
            if (!is_null($display)) {
                gtk_style_context_add_provider_for_display($display, $this->cssProvider, GTK_STYLE_PROVIDER_PRIORITY_APPLICATION);
            }
        }
        $this->cssProvider->loadFromString(implode("\n", $this->cssRules));
    }

    private function gtkAlign(Align $align): GtkAlign
    {
        return match ($align) {
            Align::START => GtkAlign::START,
            Align::CENTER => GtkAlign::CENTER,
            Align::END => GtkAlign::END,
            Align::FILL => GtkAlign::FILL,
        };
    }
}
