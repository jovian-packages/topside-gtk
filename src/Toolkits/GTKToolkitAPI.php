<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use Closure;
use WeakMap;
use GError;
use GFile;
use GListModel;
use GListStore;
use GdkDisplay;
use GSettings;
use GSettingsSchemaSource;
use GtkAboutDialog;
use GtkAlign;
use GtkCssProvider;
use GtkFileDialog;
use GtkFileFilter;
use GtkGestureClick;
use GtkJustification;
use GtkLabel;
use GtkOverflow;
use GtkUriLauncher;
use GtkWidget;
use GtkWindow;
use IntlDatePatternGenerator;
use Jovian\UIToolkits\GTK\Menus\GTKContextMenu;
use Jovian\UIToolkits\GTK\UI\GTKButton;
use Jovian\UIToolkits\GTK\UI\GTKOverlay;
use Jovian\UIToolkits\GTK\Windowing\GTKWindowFrame;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\ToolkitAPI;
use Surface\Contracts\Toolkits\Clipboard;
use Surface\Contracts\Toolkits\Trash;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\NativeDialog;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\FontWeight;
use Surface\Contracts\Toolkits\UI\Style;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKSpacer;
use Surface\Contracts\Toolkits\UI\TKScrollBar;
use Surface\Contracts\Toolkits\UI\TKScrollView;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Surface\Contracts\Toolkits\UI\TKTransition;
use Surface\Contracts\Toolkits\UI\Transition;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\MixedFunctionWindow;

class GTKToolkitAPI extends ToolkitAPI
{
    protected ?GtkCssProvider $cssProvider = null;

    /** What the application's own stylesheet says, once it has been read. */
    protected ?string $appCss = null;

    /** @var array<string, string> the name of a class or of keyframes => its CSS rule */
    protected array $cssRules = [];

    /** @var array<string, string> primitive uuid => current CSS class */
    protected array $appliedClasses = [];

    /** @var array<string, GtkGestureClick> */
    protected array $clickWatchers = [];

    /** @var array<string, string> the CSS class of the transition each widget is in, by its primitive's uuid */
    protected array $transitions = [];

    /** @var WeakMap<TKPrimitive, WidgetHolder> what holds each widget to a shape or a most size */
    protected WeakMap $holders;

    protected ?GTKContextMenu $contextMenu = null;

    protected readonly GTKFileDrops $fileDrops;

    protected readonly GTKAppearance $appearance;

    /** @var array<string, Closure(): void> what stops hearing each window's appearance change, by its name */
    protected array $appearanceWatches = [];

    /**
     * @param string|null $stylesheet a file of GTK's CSS for the application's widgets, over the theme
     */
    public function __construct(
        protected readonly ?string $stylesheet = null,
    ) {
        $this->holders = new WeakMap();
        $this->fileDrops = new GTKFileDrops();
        $this->appearance = new GTKAppearance();
    }

    public function mountRootContent(MixedFunctionWindow $window, TKColumn $content): void
    {
        $nativeWindow = $window->nativeWindow();
        $nativeWidget = $content->native();

        if ($nativeWindow instanceof GtkWindow && $nativeWidget instanceof GtkWidget) {
            if (is_null($this->cssProvider)) {
                $this->reloadCss();
            }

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

        if ($style->fill !== $before->fill || $style->align != $before->align || $style->minSize != $before->minSize || $style->maxSize != $before->maxSize || $style->aspectRatio !== $before->aspectRatio || $style->margin != $before->margin) {
            $this->hold($primitive, $widget, $style);
        }

        if ($style->fill !== $before->fill || $style->align != $before->align || $style->minSize != $before->minSize || $style->maxSize != $before->maxSize || $style->aspectRatio !== $before->aspectRatio) {
            $this->place($primitive);
            // What holds it may now take the room along its axis, or no longer.
            $parent = $primitive->parent();
            if ($style->fill !== $before->fill && !is_null($parent)) {
                $this->place($parent);
            }
        }

        if ($style->minSize != $before->minSize || $style->maxSize != $before->maxSize || $style->aspectRatio !== $before->aspectRatio || $style->wrap !== $before->wrap) {
            // GTK works out a wrapped label's least height at its least width, which is one word:
            // a paragraph then asks for a line a word and pushes its page past the window. A
            // wrapped label is given a least width of its own, so its least height is a few lines.
            $narrowest = $widget instanceof GtkLabel && $style->wrap === true ? 160 : -1;
            $widget->setSizeRequest(
                ($style->minSize?->width ?? 0) > 0 ? $style->minSize->width : $narrowest,
                ($style->minSize?->height ?? 0) > 0 ? $style->minSize->height : -1,
            );

            if ($primitive instanceof GTKOverlay) {
                $primitive->measureChildren(($style->maxSize?->width ?? 0) <= 0 && ($style->maxSize?->height ?? 0) <= 0 && is_null($style->aspectRatio));
            }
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

        // A button's text is the label inside it, and its row sits at the side the text is aligned to.
        $text = $primitive instanceof GTKButton ? $primitive->textWidget() : $widget;
        if ($primitive instanceof GTKButton && $style->textAlign !== $before->textAlign && !is_null($style->textAlign)) {
            $primitive->contentWidget()->setHalign(match ($style->textAlign) {
                TextAlign::LEFT => GtkAlign::START,
                TextAlign::CENTER => GtkAlign::CENTER,
                TextAlign::RIGHT => GtkAlign::END,
            });
        }

        if ($text instanceof GtkLabel) {
            $widget = $text;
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
            $widget = $primitive->native();
        }

        if ($style->tooltip !== $before->tooltip) {
            $widget->setTooltipText($style->tooltip);
        }

        if ($style->cursor !== $before->cursor && !is_null($style->cursor)) {
            $widget->setCursorFromName(self::cursorName($style->cursor));
        }

        $this->applyCssStyle($primitive->uuid(), $widget, $style);
    }

    /**
     * Plays a transition as a CSS animation, which GTK runs on its frame clock. Its keyframes name
     * the hidden state, see-through or moved off: a widget that appears runs from there to its own
     * look, and one that disappears runs from its own look to there and is held until Topside
     * hides it when the time is up.
     */
    public function beginTransition(TKPrimitive $primitive, Transition $transition, bool $appearing): void
    {
        $widget = $primitive->native();
        if (!$widget instanceof GtkWidget) {
            return;
        }

        $uuid = $primitive->uuid();
        $this->clearTransition($uuid, $widget);

        // How far off a moved widget starts: its own length, or before it has been laid out, that
        // of the nearest widget around it that has: a drawer shown together with what holds it has
        // no length yet, and neither has its holder.
        $sized = $widget;
        while ($sized->getWidth() <= 0 && !is_null($sized->getParent())) {
            $sized = $sized->getParent();
        }
        $width = $sized->getWidth();
        $height = $sized->getHeight();
        $hidden = match ($transition->kind) {
            TKTransition::FADE => 'opacity: 0;',
            TKTransition::SLIDE_DOWN => "opacity: 0; transform: translateY(-{$height}px);",
            TKTransition::MOVE_RIGHT => "transform: translateX({$width}px);",
        };
        $keyframes = $this->cssKeyframes(($appearing ? 'from' : 'to')." { {$hidden} }");
        $milliseconds = (int) round($transition->seconds * 1000);
        $class = $this->cssClass("animation: {$keyframes} {$milliseconds}ms ease-out".($appearing ? ';' : ' forwards;'));

        $widget->addCssClass($class);
        $this->transitions[$uuid] = $class;
    }

    public function endTransition(TKPrimitive $primitive, bool $appeared): void
    {
        $widget = $primitive->native();
        if ($widget instanceof GtkWidget) {
            $this->clearTransition($primitive->uuid(), $widget);
        }
    }

    private function clearTransition(string $uuid, GtkWidget $widget): void
    {
        if (isset($this->transitions[$uuid])) {
            $widget->removeCssClass($this->transitions[$uuid]);
            unset($this->transitions[$uuid]);
        }
    }

    /**
     * The name of the CSS keyframes $frames describe, made the first time they are asked for.
     */
    private function cssKeyframes(string $frames): string
    {
        $name = 'tk-'.substr(sha1($frames), 0, 10);

        if (!isset($this->cssRules[$name])) {
            $this->cssRules[$name] = "@keyframes {$name} { {$frames} }";
            $this->reloadCss();
        }

        return $name;
    }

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

    public function watchFileDrops(TKPrimitive $primitive, bool $watching): void
    {
        $widget = $primitive->native();

        if ($widget instanceof GtkWidget) {
            $watching ? $this->fileDrops->accept($primitive, $widget) : $this->fileDrops->forget($primitive, $widget);
        }
    }

    /**
     * GTK draws every window of an application from one theme, so all of them have the appearance the last
     * one was given.
     */
    public function applyAppearance(MixedFunctionWindow $window, Appearance $appearance): bool
    {
        return $this->appearance->apply($appearance);
    }

    public function shownAppearance(MixedFunctionWindow $window): ?Appearance
    {
        return $this->appearance->shown();
    }

    public function watchAppearance(MixedFunctionWindow $window, ?Closure $changed): void
    {
        $stop = $this->appearanceWatches[$window->name()] ?? null;
        unset($this->appearanceWatches[$window->name()]);

        if (!is_null($stop)) {
            $stop();
        }

        if (!is_null($changed)) {
            $this->appearanceWatches[$window->name()] = $this->appearance->watch($changed);
        }
    }

    public function bringForward(MixedFunctionWindow $window): bool
    {
        $nativeWindow = $window->nativeWindow();

        if (!$nativeWindow instanceof GtkWindow) {
            return false;
        }

        $nativeWindow->present();

        return true;
    }

    public function clipboard(): ?Clipboard
    {
        return GTKClipboard::ofDisplay();
    }

    public function trash(): ?Trash
    {
        return new GTKTrash();
    }

    /**
     * The order of the locale the system writes times in, with the clock the desktop is set to where it keeps
     * one of its own. Told by ext-intl, and null without it.
     */
    public function datePattern(string $fields): ?string
    {
        if (!class_exists(IntlDatePatternGenerator::class)) {
            return null;
        }

        $locale = array_find(
            [getenv('LC_ALL'), getenv('LC_TIME'), getenv('LANG')],
            static fn (string|false $named): bool => is_string($named) && !in_array($named, ['', 'C', 'POSIX', 'C.UTF-8'], true),
        ) ?? 'en_US';

        $clock = $this->desktopClock();

        return new IntlDatePatternGenerator(explode('.', $locale)[0])
            ->getBestPattern(is_null($clock) ? $fields : str_replace('j', $clock, $fields)) ?: null;
    }

    /**
     * The hour's letter for the 12- or 24-hour clock the desktop shows, or null for one that does not say.
     */
    private function desktopClock(): ?string
    {
        $name = 'org.gnome.desktop.interface';

        if (!GSettingsSchemaSource::getDefault()?->lookup($name, true)?->hasKey('clock-format')) {
            return null;
        }

        return GSettings::new($name)->getString('clock-format') === '12h' ? 'h' : 'H';
    }

    /**
     * GTK's name for a cursor, which is CSS's; null for the one a widget has by itself.
     */
    public static function cursorName(?Cursor $cursor): ?string
    {
        return match ($cursor) {
            null, Cursor::DEFAULT => null,
            Cursor::POINTER => 'pointer',
            Cursor::TEXT => 'text',
            Cursor::RESIZE_HORIZONTAL => 'ew-resize',
            Cursor::RESIZE_VERTICAL => 'ns-resize',
            Cursor::NOT_ALLOWED => 'not-allowed',
        };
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
        if (!is_null($request->folder)) {
            $dialog->setInitialFolder(GFile::newForPath($request->folder));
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

    /**
     * GTK's dialog picks files or picks folders, never either.
     */
    public function canOpen(OpenRequest $request): bool
    {
        return $request->choose === OpenKind::FILES || ($request->choose === OpenKind::FOLDERS && !$request->several);
    }

    public function showOpenDialog(MixedFunctionWindow $window, OpenRequest $request, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();

        if (!$nativeWindow instanceof GtkWindow) {
            $answered(null);

            return;
        }

        $dialog = $this->openDialog($request);
        $read = match (true) {
            $request->choose === OpenKind::FOLDERS => static fn ($result): ?string => $dialog->selectFolderFinish($result)->getPath(),
            $request->several => fn ($result): array => $this->paths($dialog->openMultipleFinish($result)),
            default => static fn ($result): ?string => $dialog->openFinish($result)->getPath(),
        };
        $finish = static function ($source, $result) use ($read, $answered): void {
            try {
                $picked = $read($result);
            } catch (GError) {
                // Dismissed.
                $picked = null;
            }

            $answered($picked === [] ? null : $picked);
        };

        match (true) {
            $request->choose === OpenKind::FOLDERS => $dialog->selectFolder($nativeWindow, null, $finish),
            $request->several => $dialog->openMultiple($nativeWindow, null, $finish),
            default => $dialog->open($nativeWindow, null, $finish),
        };
    }

    /**
     * The dialog for a request, before it is shown.
     */
    protected function openDialog(OpenRequest $request): GtkFileDialog
    {
        $dialog = GtkFileDialog::new();

        if (!is_null($request->title)) {
            $dialog->setTitle($request->title);
        }

        if (!is_null($request->folder)) {
            $dialog->setInitialFolder(GFile::newForPath($request->folder));
        }

        if ($request->extensions !== [] && $request->choose === OpenKind::FILES) {
            $filter = GtkFileFilter::new();
            $filter->setName(implode(', ', array_map(static fn (string $extension): string => "*.{$extension}", $request->extensions)));

            foreach ($request->extensions as $extension) {
                $filter->addPattern("*.{$extension}");
            }

            $filters = GListStore::new('GtkFileFilter');
            $filters->append($filter);
            $dialog->setFilters($filters);
        }

        return $dialog;
    }

    /**
     * @return list<string>
     */
    private function paths(GListModel $files): array
    {
        $paths = [];

        for ($index = 0; $index < $files->getNItems(); $index++) {
            $file = $files->getItem($index);
            $path = $file instanceof GFile ? $file->getPath() : null;

            if (!is_null($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    public function showAlertDialog(MixedFunctionWindow $window, Alert $alert, Closure $answered): void
    {
        $nativeWindow = $window->nativeWindow();
        if (!$nativeWindow instanceof GtkWindow) {
            $answered($alert->cancel >= 0 ? $alert->cancel : $alert->default);

            return;
        }

        $dialog = g_object_new_with_properties('GtkAlertDialog', ['message'], [$alert->message]);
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

    public function makeDialog(MixedFunctionWindow $window, TKColumn $content): ?NativeDialog
    {
        $over = $window->nativeWindow();
        $widget = $content->native();

        return $over instanceof GtkWindow && $widget instanceof GtkWidget
            ? new GTKDialog($over, $content, $widget, $this->pressButton(...))
            : null;
    }

    /**
     * Presses the first button shown and enabled in a primitive whose role is asked for.
     *
     * @param Closure(ButtonRole): bool $wanted
     * @return bool whether there was one
     */
    public function pressButton(TKPrimitive $in, Closure $wanted): bool
    {
        if (!$in->isVisible() || !$in->isEnabled()) {
            return false;
        }

        if ($in instanceof GTKButton && $wanted($in->role())) {
            // Activating it would show it pressed for a while first, and the dialog may be gone by then.
            g_signal_emit_by_name($in->native(), 'clicked');

            return true;
        }

        return $in instanceof TKPrimitiveGroup && array_any($in->children(), fn (TKPrimitive $child): bool => $this->pressButton($child, $wanted));
    }

    public function showContextMenu(TKPrimitive $on, Menu $menu, float $x, float $y, Closure $answered): bool
    {
        $widget = $on->native();

        if (!$widget instanceof GtkWidget || is_null($widget->getRoot())) {
            return false;
        }

        $this->contextMenu = $opening = new GTKContextMenu($menu, $widget, $x, $y, function (?string $id, ?string $option) use (&$opening, $answered): void {
            if ($this->contextMenu === $opening) {
                $this->contextMenu = null;
            }

            $answered($id, $option);
        });
        $opening->open();

        return true;
    }

    public function closeContextMenu(): void
    {
        $this->contextMenu?->cancel();
        $this->contextMenu = null;
    }

    /** The menu that is open. */
    public function contextMenu(): ?GTKContextMenu
    {
        return $this->contextMenu;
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

    /**
     * The name of a CSS class that carries $declarations, made the first time they are asked for.
     * For a widget's own look, apart from its style: a row's padding, a borderless button.
     */
    public function cssClass(string $declarations): string
    {
        $className = 'ts-'.substr(sha1($declarations), 0, 10);

        if (!isset($this->cssRules[$className])) {
            $this->cssRules[$className] = ".{$className} { {$declarations} }";
            $this->reloadCss();
        }

        return $className;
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
            $decls[] = "font-size: {$style->font->size}px; font-weight: {$w};";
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

        $className = $this->cssClass(implode(' ', $decls));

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
        $this->cssProvider->loadFromString(implode("\n", [$this->appCss ??= (string) (is_null($this->stylesheet) ? '' : file_get_contents($this->stylesheet)), ...$this->cssRules]));
    }

    /**
     * The widget that stands for a primitive among its parent's children: its own, or its holder.
     */
    public function outer(TKPrimitive $primitive): ?GtkWidget
    {
        $native = $primitive->native();

        return $native instanceof GtkWidget ? ($this->holders[$primitive]->widget ?? $native) : null;
    }

    /**
     * Holds a widget to the shape or the most size its style has, in a holder that takes its place
     * the first time it needs one and stays from then on.
     */
    private function hold(TKPrimitive $primitive, GtkWidget $widget, Style $style): void
    {
        if (isset($this->holders[$primitive])) {
            $this->holders[$primitive]->hold($style);

            return;
        }

        $parent = $primitive->parent();
        if ($primitive instanceof TKSpacer || !HeldSize::needed($style) || is_null($parent) || !method_exists($parent, 'restand')) {
            return;
        }

        $parent->restand($primitive, function () use ($primitive, $widget, $style): void {
            $this->holders[$primitive] = new WidgetHolder($widget, $style);
        });
    }

    /**
     * Places a widget in the room its parent gives it, by its own style, as Topside's other
     * toolkits do.
     *
     * In a column, a row or a scroll view's content: along the axis it takes the spare room when
     * it fills that way; across the axis it is stretched when it fills across or its align says
     * so, and held at the start, the center or the end when its align says that. A column stretches
     * a child that says nothing, so a label has a width to wrap to; a row centers a control, as
     * controls sit beside one another, and stretches a box, so boxes side by side start level. A row or a column that holds a spacer of its own, or a
     * child that fills along it, takes the room there is along its axis, whatever its align says.
     *
     * Anywhere else it is stretched on an axis it fills, and otherwise sits where its align says.
     *
     * A widget with a shape or a most size stands in its parent as its holder, which is what is
     * placed here: one that fills up to a most size is stretched, and the holder keeps the widget to
     * that size. One with a most size that does not fill that way is held at the start instead of
     * stretched, and one with a shape is not stretched on the side its shape decides.
     */
    public function place(TKPrimitive $primitive): void
    {
        $widget = $this->outer($primitive);
        if (is_null($widget)) {
            return;
        }

        $style = $primitive->style();
        $parent = $primitive->parent();
        $down = $parent instanceof TKColumn || ($parent instanceof TKScrollView && !($parent->horizontal() && !$parent->vertical()));
        $along = $parent instanceof TKRow || ($parent instanceof TKScrollView && !$down);

        $wide = $style->fill === Fill::BOTH || $style->fill === Fill::HORIZONTAL || $this->spreads($primitive, true);
        $shaped = ($style->aspectRatio ?? 0.0) > 0.0;
        // The height of a shape follows its width, so filling both ways fills across.
        $tall = ($style->fill === Fill::BOTH && !$shaped) || $style->fill === Fill::VERTICAL || $this->spreads($primitive, false);
        $horizontal = $style->align?->horizontal;
        $vertical = $style->align?->vertical;

        if ($primitive instanceof TKSpacer && is_null($style->fill)) {
            // A spacer takes the spare room along its parent's axis, unless its style holds it to a
            // length: a most size of nothing is a length too, as a lazy list's empty lead is.
            $wide = !$down && is_null($style->maxSize);
            $tall = !$along && is_null($style->maxSize);
        }

        $halign = match (true) {
            $along => GtkAlign::FILL,
            // Filling up to a most width: its holder is stretched, and places it at that width by its align.
            $wide && HeldSize::capsWidth($style) => GtkAlign::FILL,
            $horizontal === Align::FILL, $wide && (is_null($horizontal) || $horizontal === Align::START) => GtkAlign::FILL,
            !is_null($horizontal) => $this->gtkAlign($horizontal),
            default => GtkAlign::FILL,
        };
        $valign = match (true) {
            $down => GtkAlign::FILL,
            $tall && HeldSize::capsHeight($style) => GtkAlign::FILL,
            $vertical === Align::FILL, $tall && (is_null($vertical) || $vertical === Align::START) => GtkAlign::FILL,
            !is_null($vertical) => $this->gtkAlign($vertical),
            // In a row a control sits at the middle of the line; a box is stretched, so boxes side by side start level.
            // A scroll bar has a length only from what it lies beside.
            default => $along && !$primitive instanceof TKPrimitiveGroup && !$primitive instanceof TKScrollBar ? GtkAlign::CENTER : GtkAlign::FILL,
        };

        if ($halign === GtkAlign::FILL && !$along && ((($style->maxSize?->width ?? 0) > 0 && !$wide) || ($shaped && $tall))) {
            $halign = is_null($horizontal) || $horizontal === Align::FILL ? GtkAlign::START : $this->gtkAlign($horizontal);
        }
        if ($valign === GtkAlign::FILL && !$down && ((($style->maxSize?->height ?? 0) > 0 && !($tall && HeldSize::capsHeight($style))) || ($shaped && !$tall))) {
            $valign = $along ? GtkAlign::CENTER : GtkAlign::START;
        }

        $widget->setHexpand($wide);
        $widget->setVexpand($tall);
        $widget->setHalign($halign);
        $widget->setValign($valign);
    }

    /**
     * Whether a primitive is a row (asked about width) or a column (about height) that holds a
     * spacer no style holds to a length, or a child that fills along the box's axis. Either is
     * there to take spare room, so the box that holds it takes what its parent has to give.
     */
    private function spreads(TKPrimitive $box, bool $wide): bool
    {
        if (!($wide ? $box instanceof TKRow : $box instanceof TKColumn)) {
            return false;
        }

        foreach ($box->children() as $inside) {
            $style = $inside->style();
            $held = $wide ? $style->maxSize?->width : $style->maxSize?->height;

            if ($inside instanceof TKSpacer && is_null($style->fill) && (is_null($held) || $held <= 0)) {
                return true;
            }
            // A shape that fills both ways takes the room across, and its height from that.
            if ($style->fill === ($wide ? Fill::HORIZONTAL : Fill::VERTICAL) || ($style->fill === Fill::BOTH && ($wide || ($style->aspectRatio ?? 0.0) <= 0.0))) {
                return true;
            }
        }

        return false;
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
