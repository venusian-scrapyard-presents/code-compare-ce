<?php

namespace Tests\Fixtures;

use RuntimeException;

/**
 * A real folder in the system's temporary directory, filled by a test and removed after it.
 */
class FolderFixture
{
    public readonly string $path;

    public function __construct()
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'codecompare-'.bin2hex(random_bytes(8));

        if (! mkdir($path, 0755, true)) {
            throw new RuntimeException("The fixture folder [{$path}] could not be made.");
        }

        $this->path = realpath($path);
    }

    /**
     * Make a file of a given size, and any folder missing above it.
     */
    public function file(string $name, int $size = 0, ?int $modified = null): string
    {
        $path = $this->at($name);

        $this->makeFolder(dirname($path));
        file_put_contents($path, str_repeat('x', $size));

        if (! is_null($modified)) {
            touch($path, $modified);
        }

        return $path;
    }

    /**
     * Make a folder, and any folder missing above it.
     */
    public function folder(string $name): string
    {
        return $this->makeFolder($this->at($name));
    }

    /**
     * Make a symbolic link holding the target exactly as given.
     */
    public function link(string $name, string $target): string
    {
        $path = $this->at($name);

        $this->makeFolder(dirname($path));
        symlink($target, $path);

        return $path;
    }

    public function at(string $name): string
    {
        return $this->path.DIRECTORY_SEPARATOR.$name;
    }

    /**
     * Whether the volume holding the fixture tells `probe` from `PROBE`.
     */
    public function volumeIsCaseSensitive(): bool
    {
        $probe = $this->file('case-probe');
        $sensitive = ! file_exists($this->at('CASE-PROBE'));
        unlink($probe);

        return $sensitive;
    }

    public function remove(): void
    {
        $this->removePath($this->path);
    }

    protected function makeFolder(string $path): string
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }

        return $path;
    }

    protected function removePath(string $path): void
    {
        if (is_link($path) || ! is_dir($path)) {
            unlink($path);

            return;
        }

        chmod($path, 0755);

        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            $this->removePath($path.DIRECTORY_SEPARATOR.$name);
        }

        rmdir($path);
    }
}
