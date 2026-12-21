<?php

namespace Jovian\UIToolkits\GTK\UI\Concerns;

use GFile;
use GtkMediaFile;

/**
 * A media widget over a GtkMediaFile, which plays through the media module GTK finds. Each source has a
 * GtkMediaFile of its own, so nothing one source still tells is taken for the next one's.
 */
trait PlaysWithMediaFile
{
    protected ?GtkMediaFile $stream = null;

    /** Where to go, in seconds, once the source is known well enough to be moved in. */
    private ?float $awaited = null;

    /** Whether the last mail said that it plays. */
    private bool $toldPlaying = false;

    /**
     * Shows the stream, or nothing.
     */
    abstract protected function showStream(?GtkMediaFile $stream): void;

    public function position(): float
    {
        // GTK puts the timestamp of a stream that ended back to 0.
        return $this->awaited
            ?? ($this->stream?->getEnded() ? $this->duration() : null)
            ?? (($this->stream?->getTimestamp() ?? 0) / 1_000_000);
    }

    public function duration(): ?float
    {
        $duration = $this->stream?->getDuration() ?? 0;

        return ($duration > 0) ? $duration / 1_000_000 : null;
    }

    protected function applySource(?string $source): void
    {
        $this->letGo();

        if (is_null($source)) {
            return;
        }

        $remote = preg_match('#^[a-z][a-z0-9+.-]*://#i', $source) === 1;

        if (!$remote && !is_file($source)) {
            $this->failed("There is no file [{$source}].");

            return;
        }

        $stream = GtkMediaFile::new();
        $this->stream = $stream;

        foreach (['notify::playing', 'notify::ended', 'notify::error', 'notify::prepared', 'notify::volume', 'notify::muted'] as $signal) {
            g_signal_connect($stream, $signal, function () use ($stream): void {
                if ($this->stream === $stream) {
                    $this->look();
                }
            });
        }

        $stream->setFile($remote ? GFile::newForUri($source) : GFile::newForPath(realpath($source)));

        if (is_null($stream->getError())) {
            // Muted first: what the stream tells of its volume is taken up with whether it is muted.
            $stream->setMuted($this->muted);
            $stream->setVolume($this->volume);
            $stream->setLoop($this->loop);
        }

        $this->showStream($stream);
        $this->look();
    }

    protected function applyPlay(): void
    {
        $this->stream?->play();
    }

    protected function applyPause(): void
    {
        $this->stream?->pause();
    }

    protected function applySeek(float $seconds): void
    {
        if (!is_null($this->stream) && $this->stream->isPrepared()) {
            $this->stream->seek((int) round($seconds * 1_000_000));
        } else {
            $this->awaited = $seconds;
        }
    }

    protected function applyVolume(float $volume): void
    {
        $this->stream?->setVolume($volume);
    }

    protected function applyMuted(bool $muted): void
    {
        // GTK's controls put the volume of a muted stream at 0, so it is given back before the sound is.
        $this->stream?->setVolume($this->volume);
        $this->stream?->setMuted($muted);
    }

    protected function applyLoop(bool $loop): void
    {
        $this->stream?->setLoop($loop);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setSensitive($enabled);
    }

    protected function destroyNative(): void
    {
        $this->letGo();
        $this->widget->hide();
    }

    private function letGo(): void
    {
        $stream = $this->stream;
        $this->stream = null;
        $this->awaited = null;
        $this->toldPlaying = false;

        if (!is_null($stream)) {
            $this->showStream(null);
            $stream->pause();
            $stream->clear();
        }
    }

    /**
     * Takes up what the stream does now, and posts it when it is not what was last told. A person can
     * have done it, with GTK's controls.
     */
    private function look(): void
    {
        if ($this->failed) {
            return;
        }

        $error = $this->stream->getError();

        if (!is_null($error)) {
            $this->toldPlaying = false;
            $this->failed($error->getMessage() ?: "[{$this->source}] could not be played.");

            return;
        }

        $this->muted = $this->stream->getMuted();

        if (!$this->muted) {
            $this->volume = $this->stream->getVolume();
        }

        if (!is_null($this->awaited) && $this->stream->isPrepared()) {
            $seconds = $this->awaited;
            $this->awaited = null;
            $this->applySeek($seconds);
        }

        $playing = $this->stream->getPlaying();

        if (!$this->toldPlaying && $playing) {
            $this->toldPlaying = true;
            $this->startedPlaying();
        } elseif ($this->toldPlaying && !$playing) {
            $this->toldPlaying = false;
            $this->stream->getEnded() ? $this->ended() : $this->paused();
        }
    }
}
