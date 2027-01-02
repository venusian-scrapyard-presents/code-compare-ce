<?php

namespace App\Text\Saving;

/**
 * Puts bytes at a path in one move: they are written to a temporary file beside the target, which
 * is then renamed over it. Whatever goes wrong, the target holds either its old bytes or the new
 * ones, never a part.
 *
 * A symbolic link is followed, so the file it leads to is replaced and the link stays.
 */
class FileWriter
{
    /**
     * @param  string|iterable<string>  $bytes  All at once or a piece at a time.
     * @return FileStamp The stamp of the file as it now is.
     *
     * @throws SaveFailed
     */
    public static function write(string $path, string|iterable $bytes): FileStamp
    {
        $target = self::target($path);

        if (is_null($target) || ! self::canWrite($path)) {
            throw SaveFailed::notWritable($path);
        }

        if (file_exists($target) && ! is_file($target)) {
            throw SaveFailed::notAFile($path);
        }

        $temporary = dirname($target).DIRECTORY_SEPARATOR.'.codecompare-'.bin2hex(random_bytes(8));

        try {
            $isWritten = self::fill($temporary, $target, $bytes);
            $stamp = FileStamp::of($temporary);

            if (! $isWritten || is_null($stamp) || ! @rename($temporary, $target)) {
                throw SaveFailed::notWritable($path);
            }

            return $stamp;
        } finally {
            if (file_exists($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Whether a file can be put at a path, going by its folder.
     */
    public static function canWrite(string $path): bool
    {
        $target = self::target($path);
        clearstatcache();

        return ! is_null($target) && is_dir(dirname($target)) && is_writable(dirname($target));
    }

    /**
     * Whether the file at a path is there and marked as one not to write to. Replacing it would
     * work all the same, so it is for the user to say.
     */
    public static function isProtected(string $path): bool
    {
        clearstatcache(true, $path);

        return is_file($path) && (! is_writable($path) || (fileperms($path) & 0222) === 0);
    }

    /**
     * Write the temporary file, with the permissions of the target when there is one.
     */
    private static function fill(string $temporary, string $target, string|iterable $bytes): bool
    {
        clearstatcache(true, $target);

        $permissions = file_exists($target) ? fileperms($target) & 07777 : null;

        if (! is_null($permissions) && ! self::isProtected($target)) {
            self::copyWithAttributes($target, $temporary);
        }

        $file = @fopen($temporary, 'wb');

        if ($file === false) {
            return false;
        }

        $isWritten = true;

        foreach (is_string($bytes) ? [$bytes] : $bytes as $piece) {
            $isWritten = $isWritten && @fwrite($file, $piece) === strlen($piece);
        }

        $isWritten = fflush($file) && $isWritten;

        // Not every disk can say that the bytes have arrived, so the answer decides nothing.
        @fsync($file);
        fclose($file);

        if (! is_null($permissions)) {
            @chmod($temporary, $permissions);
        }

        return $isWritten;
    }

    /**
     * Start the temporary file as a copy of the target, so that what else the system keeps with a
     * file, such as its tags and extended attributes, is still there once the bytes are replaced.
     * PHP's own copy keeps none of it. Where the system's command does not work, nothing is copied
     * and the file is written from nothing.
     */
    private static function copyWithAttributes(string $target, string $temporary): void
    {
        $keep = PHP_OS_FAMILY === 'Linux' ? '--preserve=all' : '-p';
        $nowhere = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r+'];
        $process = @proc_open(['cp', $keep, '--', $target, $temporary], [$nowhere, $nowhere, $nowhere], $pipes);

        if (is_resource($process)) {
            proc_close($process);
        }
    }

    /**
     * The path a chain of symbolic links ends at, there or not. Null when it ends nowhere.
     */
    private static function target(string $path): ?string
    {
        for ($links = 0; $links < 40; $links++) {
            clearstatcache(true, $path);

            if (! is_link($path)) {
                return $path;
            }

            $next = readlink($path);
            $path = str_starts_with($next, DIRECTORY_SEPARATOR) ? $next : dirname($path).DIRECTORY_SEPARATOR.$next;
        }

        return null;
    }
}
