<?php

namespace Jovian\UIToolkits\GTK\Windowing;

use Surface\Windowing\LibrarySleeper;
use Surface\Contracts\Windowing\Exceptions\LoopResourceException;

class GTKSleeper extends LibrarySleeper
{
    /**
     * The tag of the watch in place, or 0 once it has reported and is gone.
     */
    protected int $watch = 0;

    protected function watch(): void
    {
        if(!$this->watch)
        {
            $this->watch = $this->api()->watchDescriptor($this->descriptor, function(): void {
                $this->watch = 0;
            });

            if(!$this->watch)
            {
                throw LoopResourceException::descriptorUnwatchable('GTK', $this->descriptor);
            }
        }
    }

    protected function unwatch(): void
    {
        if($this->watch)
        {
            $this->api()->unwatchDescriptor($this->watch);
            $this->watch = 0;
        }
    }

    private function api(): GTKWindowingAPI
    {
        /** @var GTKWindowingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }
}
