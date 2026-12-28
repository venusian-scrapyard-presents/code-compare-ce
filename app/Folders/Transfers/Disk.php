<?php

namespace App\Folders\Transfers;

use Closure;

/**
 * Asks things of the disk, and says why when they do not work.
 */
class Disk
{
    /**
     * Do something that gives false when it fails, and that then warns with the system's reason.
     *
     * @template T
     *
     * @param  Closure(): T  $act
     * @param  string  $otherwise  What to say when it fails, without the reason.
     * @return T
     *
     * @throws TransferFailed
     */
    public static function do(Closure $act, string $otherwise): mixed
    {
        $message = null;

        set_error_handler(function (int $level, string $warning) use (&$message): bool {
            $message = $warning;

            return true;
        });

        try {
            $result = $act();
        } finally {
            restore_error_handler();
        }

        return $result === false ? throw TransferFailed::because($otherwise, $message) : $result;
    }

    /**
     * What is at a path itself, a link not followed. Null when nothing is.
     *
     * @return array<string, int>|null
     */
    public static function look(string $path): ?array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);

        return $stat === false ? null : $stat;
    }

    /**
     * Remove a file or a link. Whether it is gone is returned.
     */
    public static function remove(string $path): bool
    {
        if (! is_null(self::look($path))) {
            @unlink($path);
        }

        return is_null(self::look($path));
    }
}
