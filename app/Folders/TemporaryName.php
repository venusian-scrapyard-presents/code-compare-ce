<?php

namespace App\Folders;

/**
 * The name of the hidden file the app writes beside a target before it renames it into place:
 * `.codecompare-` and 16 hexadecimal digits in small letters.
 */
class TemporaryName
{
    /**
     * A new name, which nothing else has.
     */
    public static function make(): string
    {
        return '.codecompare-'.bin2hex(random_bytes(8));
    }

    /**
     * Whether a name is one that the app makes. Any other is the user's.
     */
    public static function matches(string $name): bool
    {
        return preg_match('/\A\.codecompare-[0-9a-f]{16}\z/', $name) === 1;
    }
}
