<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use GError;
use GdkDisplay;
use GMainContext;
use GCancellable;
use GdkClipboard;
use GAsyncResult;
use Surface\Contracts\Toolkits\Clipboard;

/**
 * Text on a display's clipboard. Another program holds what was copied there, and GTK asks it without
 * waiting: reading turns GTK's loop until the program has answered, and gives up on one that does not.
 */
class GTKClipboard implements Clipboard
{
    /** The seconds another program has to hand over its text. */
    protected float $patience = 1.0;

    public function __construct(
        protected GdkClipboard $clipboard,
    ) {}

    public static function ofDisplay(): ?static
    {
        $display = GdkDisplay::getDefault();

        return is_null($display) ? null : new static($display->getClipboard());
    }

    public function writeText(string $text): bool
    {
        $this->clipboard->setText($text);

        return true;
    }

    public function readText(): ?string
    {
        $text = null;
        $isAnswered = false;
        $cancellable = GCancellable::new();

        $this->clipboard->readTextAsync($cancellable, function (GdkClipboard $clipboard, GAsyncResult $result) use (&$text, &$isAnswered): void {
            $isAnswered = true;

            try {
                $text = $clipboard->readTextFinish($result);
            } catch (GError) {
                // There is no text on it, or whoever held it is gone.
                $text = null;
            }
        });

        $end = microtime(true) + $this->patience;

        while (!$isAnswered && microtime(true) < $end) {
            if (!GMainContext::default()->iteration(false)) {
                usleep(1000);
            }
        }

        if (!$isAnswered) {
            $cancellable->cancel();
        }

        return $text;
    }
}
