<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use GFile;
use GError;
use Surface\Contracts\Toolkits\Trash;

/**
 * The user's trash, through GIO. What it takes can be put back from the file manager. A disk with no trash
 * of its own, such as some network ones, refuses, and GIO says so.
 */
class GTKTrash implements Trash
{
    public function available(): bool
    {
        return true;
    }

    public function put(string $path): ?string
    {
        try {
            GFile::newForPath($path)->trash(null);

            return null;
        } catch (GError $error) {
            return $error->getMessage();
        }
    }
}
