<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use GtkWindow;
use GtkMediaFile;
use Surface\Media\MediaPlayerManager;
use Surface\Contracts\Media\PlaysMedia;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\UI\TKRadioGroup;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKScrollBar;
use Surface\Contracts\Toolkits\UI\TKFlow;
use Surface\Contracts\Toolkits\UI\TKGrid;
use Surface\Contracts\Toolkits\UI\TKLink;
use Surface\Contracts\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TKFixed;
use Surface\Contracts\Toolkits\UI\TKAudio;
use Surface\Contracts\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\TKLabel;
use Surface\Contracts\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\TKSpacer;
use Surface\Contracts\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\TKCanvas;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKSlider;
use Surface\Contracts\Toolkits\UI\TKToggle;
use Surface\Contracts\Toolkits\UI\TKOverlay;
use Surface\Contracts\Toolkits\UI\TKSpinner;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKCheckbox;
use Surface\Contracts\Toolkits\UI\TKComboBox;
use Surface\Contracts\Toolkits\UI\TKDropdown;
use Surface\Contracts\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\TKTextArea;
use Surface\Contracts\Toolkits\UI\TKSeparator;
use Surface\Contracts\Toolkits\UI\TKSplitView;
use Surface\Contracts\Toolkits\UI\TKTextInput;
use Surface\Contracts\Toolkits\UI\TKDatepicker;
use Surface\Contracts\Toolkits\UI\TKScrollView;
use Surface\Contracts\Toolkits\UI\TKProgressBar;
use Surface\Contracts\Toolkits\UI\TKToggleButton;
use Surface\Contracts\Toolkits\UI\TKCollectionView;
use Surface\Contracts\Toolkits\UI\TKSegmentedControl;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Jovian\UIToolkits\GTK\Menus\GTKMenuBar;
use Jovian\UIToolkits\GTK\UI\GTKRadioGroup;
use Jovian\UIToolkits\GTK\UI\GTKRow;
use Jovian\UIToolkits\GTK\UI\GTKScrollBar;
use Jovian\UIToolkits\GTK\UI\GTKFlow;
use Jovian\UIToolkits\GTK\UI\GTKGrid;
use Jovian\UIToolkits\GTK\UI\GTKLink;
use Jovian\UIToolkits\GTK\UI\GTKTree;
use Jovian\UIToolkits\GTK\UI\GTKFixed;
use Jovian\UIToolkits\GTK\UI\GTKAudio;
use Jovian\UIToolkits\GTK\UI\GTKImage;
use Jovian\UIToolkits\GTK\UI\GTKLabel;
use Jovian\UIToolkits\GTK\UI\GTKTable;
use Jovian\UIToolkits\GTK\UI\GTKVideo;
use Jovian\UIToolkits\GTK\UI\GTKPlayerAudio;
use Jovian\UIToolkits\GTK\UI\GTKPlayerVideo;
use Jovian\UIToolkits\GTK\UI\GTKSpacer;
use Jovian\UIToolkits\GTK\UI\GTKButton;
use Jovian\UIToolkits\GTK\UI\GTKCanvas;
use Jovian\UIToolkits\GTK\UI\GTKColumn;
use Jovian\UIToolkits\GTK\UI\GTKSlider;
use Jovian\UIToolkits\GTK\UI\GTKToggle;
use Jovian\UIToolkits\GTK\UI\GTKOverlay;
use Jovian\UIToolkits\GTK\UI\GTKSpinner;
use Jovian\UIToolkits\GTK\UI\GTKTabView;
use Jovian\UIToolkits\GTK\UI\GTKCheckbox;
use Jovian\UIToolkits\GTK\UI\GTKComboBox;
use Jovian\UIToolkits\GTK\UI\GTKDropdown;
use Jovian\UIToolkits\GTK\UI\GTKListView;
use Jovian\UIToolkits\GTK\UI\GTKTextArea;
use Jovian\UIToolkits\GTK\UI\GTKSeparator;
use Jovian\UIToolkits\GTK\UI\GTKSplitView;
use Jovian\UIToolkits\GTK\UI\GTKTextInput;
use Jovian\UIToolkits\GTK\UI\GTKDatepicker;
use Jovian\UIToolkits\GTK\UI\GTKScrollView;
use Jovian\UIToolkits\GTK\UI\GTKProgressBar;
use Jovian\UIToolkits\GTK\UI\GTKToggleButton;
use Jovian\UIToolkits\GTK\UI\GTKCollectionView;
use Jovian\UIToolkits\GTK\UI\GTKSegmentedControl;

class GTKToolkitBridge extends ToolkitLibraryConnectionBridge
{
    public function toolkit(): string
    {
        return 'gtk';
    }

    public function makeMenuBar(?MixedFunctionWindow $window = null): ?NativeMenuBar
    {
        $native = $window?->nativeWindow();

        return new GTKMenuBar($native instanceof GtkWindow ? $native : null, $this->menuCoordinator->isMac());
    }

    /**
     * The video and audio widgets are chosen when one is asked for: whether GTK has a media module is
     * known only once GTK is initialised.
     */
    public function primitiveFor(string $contract): ?string
    {
        return match (true) {
            ($contract === TKVideo::class) && !$this->playsWithGTK() => GTKPlayerVideo::class,
            ($contract === TKAudio::class) && !$this->playsWithGTK() => GTKPlayerAudio::class,
            default => parent::primitiveFor($contract),
        };
    }

    /**
     * Why there is no player driver to play with, or null when there is one.
     */
    public function playerRefusal(): ?string
    {
        $name = $this->app['config']['media.player'] ?? null;

        return match (true) {
            is_null($name) || ($name === '') => ($this->media() === 'player')
                ? 'config names no driver in [media.player]'
                : 'it has no media module of its own, and config names no driver in [media.player]',
            !$this->app->has(MediaPlayerManager::class)
                || !$this->app->make(MediaPlayerManager::class)->registered($name) => "no package registered a driver named [{$name}] for [media.player]",
            default => null,
        };
    }

    /**
     * A driver of its own for one widget, of the kind config.media.player names.
     */
    public function playerDriver(): PlaysMedia
    {
        return $this->app->make(MediaPlayerManager::class)->player($this->app['config']['media.player']);
    }

    private function media(): string
    {
        return (string) ($this->app['config']['ui-toolkits.libraries.gtk.media'] ?? 'auto');
    }

    private function playsWithGTK(): bool
    {
        return match ($this->media()) {
            'gtk' => true,
            'player' => false,
            default => !gtk_is_initialized() || (GtkMediaFile::new()->typeName() !== 'GtkNoMediaFile'),
        };
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new GTKToolkitAPI($this->app['config']['ui-toolkits.libraries.gtk.stylesheet']);
    }

    protected function registerPrimitives(): void
    {
        $this->registerPrimitive(TKColumn::class, GTKColumn::class)
            ->registerPrimitive(TKRow::class, GTKRow::class)
            ->registerPrimitive(TKLabel::class, GTKLabel::class)
            ->registerPrimitive(TKButton::class, GTKButton::class)
            ->registerPrimitive(TKTextInput::class, GTKTextInput::class)
            ->registerPrimitive(TKTextArea::class, GTKTextArea::class)
            ->registerPrimitive(TKCheckbox::class, GTKCheckbox::class)
            ->registerPrimitive(TKRadioGroup::class, GTKRadioGroup::class)
            ->registerPrimitive(TKScrollBar::class, GTKScrollBar::class)
            ->registerPrimitive(TKToggle::class, GTKToggle::class)
            ->registerPrimitive(TKToggleButton::class, GTKToggleButton::class)
            ->registerPrimitive(TKSegmentedControl::class, GTKSegmentedControl::class)
            ->registerPrimitive(TKDropdown::class, GTKDropdown::class)
            ->registerPrimitive(TKComboBox::class, GTKComboBox::class)
            ->registerPrimitive(TKDatepicker::class, GTKDatepicker::class)
            ->registerPrimitive(TKSlider::class, GTKSlider::class)
            ->registerPrimitive(TKProgressBar::class, GTKProgressBar::class)
            ->registerPrimitive(TKSpinner::class, GTKSpinner::class)
            ->registerPrimitive(TKSeparator::class, GTKSeparator::class)
            ->registerPrimitive(TKLink::class, GTKLink::class)
            ->registerPrimitive(TKImage::class, GTKImage::class)
            ->registerPrimitive(TKScrollView::class, GTKScrollView::class)
            ->registerPrimitive(TKSplitView::class, GTKSplitView::class)
            ->registerPrimitive(TKTabView::class, GTKTabView::class)
            ->registerPrimitive(TKGrid::class, GTKGrid::class)
            ->registerPrimitive(TKFlow::class, GTKFlow::class)
            ->registerPrimitive(TKFixed::class, GTKFixed::class)
            ->registerPrimitive(TKOverlay::class, GTKOverlay::class)
            ->registerPrimitive(TKListView::class, GTKListView::class)
            ->registerPrimitive(TKCollectionView::class, GTKCollectionView::class)
            ->registerPrimitive(TKTable::class, GTKTable::class)
            ->registerPrimitive(TKTree::class, GTKTree::class)
            ->registerPrimitive(TKSpacer::class, GTKSpacer::class)
            ->registerPrimitive(TKCanvas::class, GTKCanvas::class)
            ->registerPrimitive(TKVideo::class, GTKVideo::class)
            ->registerPrimitive(TKAudio::class, GTKAudio::class);
    }
}
