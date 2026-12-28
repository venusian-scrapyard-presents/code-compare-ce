<?php

namespace Tests\Fixtures;

/**
 * A folder kept in memory, which PHP's file functions reach as `written://folder`. It remembers every
 * path that was opened for writing, so a test can tell under which names something wrote on its way.
 */
class WrittenPaths
{
    /** @var list<string> Every path opened for writing, in order. */
    public static array $opened = [];

    /** @var array<string, string> The bytes of the files that are there, by path. */
    public static array $files = [];

    /** @var resource|null Set by PHP. */
    public $context;

    private string $path;

    /**
     * Begin with an empty folder, and give its path.
     */
    public static function begin(): string
    {
        self::$opened = [];
        self::$files = [];
        stream_wrapper_register('written', self::class);

        return 'written://folder';
    }

    public static function end(): void
    {
        stream_wrapper_unregister('written');
    }

    public function stream_open(string $path, string $mode): bool
    {
        if (! str_contains($mode, 'w')) {
            return isset(self::$files[$path]);
        }

        $this->path = $path;
        self::$opened[] = $path;
        self::$files[$path] = '';

        return true;
    }

    public function stream_write(string $bytes): int
    {
        self::$files[$this->path] .= $bytes;

        return strlen($bytes);
    }

    public function stream_flush(): bool
    {
        return true;
    }

    public function stream_close(): void {}

    /**
     * @return array<string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        if ($path !== 'written://folder' && ! isset(self::$files[$path])) {
            return false;
        }

        return [
            'dev' => 0, 'ino' => 0, 'mode' => isset(self::$files[$path]) ? 0100666 : 040777, 'nlink' => 1, 'uid' => 0,
            'gid' => 0, 'rdev' => 0, 'size' => strlen(self::$files[$path] ?? ''), 'atime' => 0, 'mtime' => 0,
            'ctime' => 0, 'blksize' => 0, 'blocks' => 0,
        ];
    }

    public function rename(string $from, string $to): bool
    {
        self::$files[$to] = self::$files[$from];
        unset(self::$files[$from]);

        return true;
    }

    public function unlink(string $path): bool
    {
        unset(self::$files[$path]);

        return true;
    }
}
