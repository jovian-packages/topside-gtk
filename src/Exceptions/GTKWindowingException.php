<?php

namespace Jovian\UIToolkits\GTK\Exceptions;

use RuntimeException;

class GTKWindowingException extends RuntimeException
{
    public static function noDisplay(): static
    {
        return new static('GTK found no display to open windows on.');
    }


}