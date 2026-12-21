<?php

namespace Jovian\UIToolkits\GTK\UI\Concerns;

use GtkBox;
use GtkLabel;
use GtkImage;
use GtkScale;
use GtkAlign;
use GtkButton;
use GtkOrientation;
use Surface\Media\Player;
use Surface\Contracts\Media\VideoFrame;
use Surface\Contracts\Media\MediaStatus;
use Surface\Contracts\Media\Mail\MediaEnded;
use Surface\Contracts\Media\Mail\MediaReady;
use Surface\Contracts\Media\Mail\MediaFailed;
use Surface\Contracts\Media\Mail\MediaPaused;
use Surface\Contracts\Media\Mail\MediaPlaying;

/**
 * A media widget over the player config.media.player names. The widget turns the player itself, from a
 * timer on GTK's main loop, and hears what it tells: none of it is the application's mail.
 *
 * GTK's media controls take a stream of GTK's alone, so the widget has a row of its own: play or pause,
 * the place in the source, the time, and the volume.
 */
trait PlaysWithMediaPlayer
{
    protected ?Player $player = null;

    protected GtkBox $bar;

    protected GtkButton $playButton;

    protected GtkScale $place;

    protected GtkLabel $time;

    protected GtkButton $muteButton;

    protected GtkScale $loudness;

    private GtkImage $playIcon;

    private GtkImage $muteIcon;

    /** Where to go, in seconds, once the source is ready. */
    private ?float $awaited = null;

    /** The timer that turns the player, while there is something to turn it for. */
    private ?int $timer = null;

    /** When the player was last asked for something or showed something, in seconds. */
    private float $stirred = 0.0;

    /** Until when the handle is left where a person put it, in seconds. */
    private float $held = 0.0;

    /** Whether the controls are being set to what the player does, and not by a person. */
    private bool $following = false;

    /**
     * Shows a picture of the source, or nothing.
     */
    abstract protected function showFrame(?VideoFrame $frame): void;

    public function position(): float
    {
        return $this->awaited ?? $this->player?->position() ?? 0.0;
    }

    public function duration(): ?float
    {
        return $this->player?->duration();
    }

    protected function applySource(?string $source): void
    {
        $this->awaited = null;
        $this->player?->close();
        $this->showFrame(null);

        if (!is_null($source)) {
            $this->player ??= $this->makePlayer();
            $this->player?->open($source);
        }

        $this->follow();
    }

    protected function applyPlay(): void
    {
        $this->player?->play();
    }

    protected function applyPause(): void
    {
        $this->player?->pause();
    }

    protected function applySeek(float $seconds): void
    {
        if ($this->player?->status() === MediaStatus::OPENING) {
            $this->awaited = $seconds;
        } else {
            $this->player?->seek($seconds);
            $this->stir();
        }
    }

    protected function applyVolume(float $volume): void
    {
        $this->player?->setVolume($volume);
        $this->follow();
    }

    protected function applyMuted(bool $muted): void
    {
        $this->player?->setMuted($muted);
        $this->follow();
    }

    protected function applyLoop(bool $loop): void
    {
        $this->player?->setLoop($loop);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function destroyNative(): void
    {
        if (!is_null($this->timer)) {
            g_source_remove($this->timer);
            $this->timer = null;
        }

        $this->player?->close();
        $this->player = null;
        $this->showFrame(null);
        $this->widget->hide();
    }

    protected function makeBar(): GtkBox
    {
        $this->bar = GtkBox::new(GtkOrientation::HORIZONTAL, 6);
        [$this->playButton, $this->playIcon] = $this->makeButton();
        $this->place = $this->makeScale(1.0, 5.0);
        $this->place->setHexpand(true);
        $this->time = GtkLabel::new('');
        [$this->muteButton, $this->muteIcon] = $this->makeButton();
        $this->loudness = $this->makeScale(0.05, 0.1);
        $this->loudness->setSizeRequest(70, -1);

        foreach ([$this->playButton, $this->place, $this->time, $this->muteButton, $this->loudness] as $control) {
            $control->setValign(GtkAlign::CENTER);
            $this->bar->append($control);
        }

        // Only the widget's own style says whether it fills what it is in.
        $this->bar->setHexpand(false);
        $this->follow();

        g_signal_connect($this->playButton, 'clicked', function (): void {
            $this->isPlaying() ? $this->pause() : $this->play();
        });
        g_signal_connect($this->muteButton, 'clicked', function (): void {
            $this->setMuted(!$this->muted);
        });
        g_signal_connect($this->place, 'value-changed', function (): void {
            if (!$this->following) {
                $this->held = $this->now() + 0.3;
                $this->seek($this->place->getValue());
            }
        });
        g_signal_connect($this->loudness, 'value-changed', function (): void {
            if (!$this->following) {
                $this->setVolume($this->loudness->getValue());
            }
        });

        return $this->bar;
    }

    /**
     * @return array{GtkButton, GtkImage}
     */
    private function makeButton(): array
    {
        $icon = GtkImage::newFromIconName(null);
        $button = GtkButton::newWithLabel('');
        $button->setChild($icon);
        $button->setHasFrame(false);

        return [$button, $icon];
    }

    private function makeScale(float $step, float $page): GtkScale
    {
        $scale = GtkScale::newWithRange(GtkOrientation::HORIZONTAL, 0.0, 1.0, $step);
        $scale->setIncrements($step, $page);
        $scale->setDrawValue(false);

        return $scale;
    }

    /**
     * A player of the driver config names. Without one the widget fails, and says what is missing.
     */
    private function makePlayer(): ?Player
    {
        $bridge = $this->kit->bridge();
        $refusal = $bridge->playerRefusal();
        $results = null;

        if (is_null($refusal)) {
            $results = new Player($bridge->playerDriver(), $this->hear(...), $this->stir(...));
            $results->setVolume($this->volume)->setMuted($this->muted)->setLoop($this->loop);
        } else {
            $this->failed("GTK has nothing to play it with: {$refusal}.");
        }

        return $results;
    }

    private function hear(object $mail): void
    {
        if ($mail instanceof MediaReady) {
            if (!is_null($this->awaited)) {
                $seconds = $this->awaited;
                $this->awaited = null;
                $this->applySeek($seconds);
            }
        } elseif ($mail instanceof MediaPlaying) {
            $this->startedPlaying();
        } elseif ($mail instanceof MediaPaused) {
            $this->paused();
        } elseif ($mail instanceof MediaEnded) {
            $this->ended();
        } elseif ($mail instanceof MediaFailed) {
            $this->failed($mail->error);
        }

        $this->follow();
    }

    /**
     * Has the player turned from now until it plays nothing and has shown nothing new for a second.
     */
    private function stir(): void
    {
        $this->stirred = $this->now();

        $this->timer ??= g_timeout_add(16, function (): bool {
            $going = $this->turn();

            if (!$going) {
                $this->timer = null;
            }

            return $going;
        });
    }

    private function turn(): bool
    {
        if (is_null($this->player) || !$this->player->turns()) {
            return false;
        }

        $this->player->turn();
        $frame = $this->player?->frame();

        if (!is_null($frame)) {
            $this->showFrame($frame);
            $this->stirred = $this->now();
        }

        $this->follow();

        return !is_null($this->player)
            && ($this->player->status()->busy() || (($this->now() - $this->stirred) < 1.0));
    }

    /**
     * Sets the controls to what the player does.
     */
    private function follow(): void
    {
        $this->following = true;

        try {
            $duration = $this->duration();
            $this->playIcon->setFromIconName($this->isPlaying() ? 'media-playback-pause-symbolic' : 'media-playback-start-symbolic');
            $this->muteIcon->setFromIconName($this->muted ? 'audio-volume-muted-symbolic' : 'audio-volume-high-symbolic');
            $this->loudness->setValue($this->volume);
            $this->place->setSensitive(!is_null($duration));
            $this->place->setRange(0.0, $duration ?? 1.0);

            if ($this->now() >= $this->held) {
                $this->place->setValue($this->position());
            }

            $this->time->setText($this->clock($this->position()).' / '.$this->clock($duration ?? 0.0));
        } finally {
            $this->following = false;
        }
    }

    private function clock(float $time): string
    {
        $seconds = (int) $time;

        return ($seconds >= 3600)
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    private function now(): float
    {
        return hrtime(true) / 1e9;
    }
}
