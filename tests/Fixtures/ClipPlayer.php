<?php

namespace Jovian\UIToolkits\GTK\Tests\Fixtures;

use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Media\MediaStatus;
use Surface\Contracts\Media\PlaysMedia;
use Surface\Contracts\Media\VideoFrame;

/** Local media for the GTK player widgets. Decode real frames and keep audio off the speakers. */
final class ClipPlayer implements PlaysMedia
{
    private ?\GstElement $pipeline = null;
    private ?\GstBus $bus = null;
    private ?\GstAppSink $pictures = null;
    private MediaStatus $status = MediaStatus::EMPTY;
    private ?string $error = null;
    private ?array $size = null;
    private bool $loop = false;
    private bool $muted = false;
    private float $volume = 1.0;

    public function __construct()
    {
        $args = null;
        gst_init_check($args);
    }

    public function open(string $source): bool
    {
        if (!is_file($source)) {
            $this->error = "Missing clip: $source";
            return false;
        }

        $this->pipeline = gst_parse_launch(
            'playbin audio-sink="fakesink sync=true" video-sink="appsink name=frames'
            .' caps=video/x-raw,format=BGRA max-buffers=1 drop=true wait-on-eos=false"',
        );
        $uri = 'file://'.implode('/', array_map(rawurlencode(...), explode('/', realpath($source))));
        gst_util_set_object_arg($this->pipeline, 'uri', $uri);
        $this->setVolume($this->volume);
        $this->setMuted($this->muted);
        $this->bus = gst_element_get_bus($this->pipeline);
        $this->status = MediaStatus::OPENING;
        gst_element_set_state($this->pipeline, GST_STATE_PAUSED);

        return true;
    }

    public function close(): void
    {
        if ($this->pipeline) {
            gst_element_set_state($this->pipeline, GST_STATE_NULL);
            if ($this->pictures) {
                gst_object_unref($this->pictures);
            }
            gst_object_unref($this->bus);
            gst_object_unref($this->pipeline);
        }
        $this->pipeline = $this->bus = $this->pictures = null;
        $this->error = $this->size = null;
        $this->status = MediaStatus::EMPTY;
    }

    public function play(): void
    {
        gst_element_set_state($this->pipeline, GST_STATE_PLAYING);
        $this->status = MediaStatus::PLAYING;
    }

    public function pause(): void
    {
        gst_element_set_state($this->pipeline, GST_STATE_PAUSED);
        $this->status = MediaStatus::PAUSED;
    }

    public function seek(float $seconds): void
    {
        gst_element_seek_simple($this->pipeline, GST_FORMAT_TIME, GST_SEEK_FLAG_FLUSH | GST_SEEK_FLAG_ACCURATE, (int) round($seconds * GST_SECOND));
    }

    public function setVolume(float $volume): void
    {
        $this->volume = $volume;
        if ($this->pipeline) {
            gst_util_set_object_arg($this->pipeline, 'volume', sprintf('%F', $volume));
        }
    }

    public function setMuted(bool $muted): void
    {
        $this->muted = $muted;
        if ($this->pipeline) {
            gst_util_set_object_arg($this->pipeline, 'mute', $muted ? 'true' : 'false');
        }
    }

    public function setLoop(bool $loop): void
    {
        $this->loop = $loop;
    }

    public function turn(): void
    {
        $events = GST_MESSAGE_ERROR | GST_MESSAGE_ASYNC_DONE | GST_MESSAGE_EOS;
        while ($this->bus && ($message = gst_bus_timed_pop_filtered($this->bus, 0, $events))) {
            try {
                if ($message->type() === GST_MESSAGE_ERROR) {
                    gst_message_parse_error($message, $details);
                } elseif ($message->type() === GST_MESSAGE_ASYNC_DONE && $this->status === MediaStatus::OPENING) {
                    $this->status = MediaStatus::READY;
                } elseif ($message->type() === GST_MESSAGE_EOS && $this->status === MediaStatus::PLAYING) {
                    if ($this->loop) {
                        $this->seek(0.0);
                    } else {
                        $this->status = MediaStatus::ENDED;
                    }
                }
            } catch (\GstError $error) {
                $this->error = $error->getMessage();
                $this->status = MediaStatus::FAILED;
            } finally {
                gst_message_unref($message);
            }
        }
    }

    public function status(): MediaStatus
    {
        return $this->status;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function position(): float
    {
        return gst_element_query_position($this->pipeline, GST_FORMAT_TIME, $time) ? $time / GST_SECOND : 0.0;
    }

    public function duration(): ?float
    {
        return gst_element_query_duration($this->pipeline, GST_FORMAT_TIME, $time) && $time >= 0 ? $time / GST_SECOND : null;
    }

    public function size(): ?array
    {
        return $this->size;
    }

    public function frame(): ?VideoFrame
    {
        $this->pictures ??= gst_bin_get_by_name($this->pipeline, 'frames');
        if (!$this->pictures || !($sample = gst_app_sink_try_pull_sample($this->pictures, 0))) {
            return null;
        }

        $buffer = gst_sample_get_buffer($sample);
        $map = new \GstMapInfo();
        if (!gst_buffer_map($buffer, $map, GST_MAP_READ)) {
            gst_sample_unref($sample);
            throw new \RuntimeException('Cannot map the decoded clip.');
        }

        $info = gst_video_info_new();
        gst_video_info_from_caps($info, gst_sample_get_caps($sample));
        $this->size = [$info->width(), $info->height()];
        $memory = new PixelMemory($map->data, $info->stride()[0]);
        gst_video_info_free($info);

        // The picture can outlive the pipeline, so the frame owns the mapping.
        return new VideoFrame($this->size[0], $this->size[1], $memory, $buffer->pts() / GST_SECOND,
            static function () use ($sample, $buffer, $map): void {
                gst_buffer_unmap($buffer, $map);
                gst_sample_unref($sample);
            },
        );
    }
}
