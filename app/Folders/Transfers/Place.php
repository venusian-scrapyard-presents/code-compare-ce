<?php

namespace App\Folders\Transfers;

use App\Folders\EntryKind;

/**
 * A path beneath a base folder. It cannot lead out of that folder by its names, and `requireFolders()`
 * makes sure that it does not do so by a link either.
 */
readonly class Place
{
    /** @var non-empty-list<string> The names from the base folder on. */
    public array $names;

    public string $path;

    /**
     * @param  string  $relative  From the base folder, with `/` between names.
     *
     * @throws TransferFailed When the path is not one of plain names.
     */
    public function __construct(
        public string $base,
        string $relative,
    ) {
        $this->names = explode('/', $relative);

        if (array_any($this->names, fn (string $name) => in_array($name, ['', '.', '..'], true) || str_contains($name, "\0"))) {
            throw new TransferFailed('This path leads out of the folder.');
        }

        $this->path = rtrim($base, '/').'/'.$relative;
    }

    /**
     * The folders above it beneath the base, the outermost first.
     *
     * @return list<self>
     */
    public function above(): array
    {
        return array_map(
            fn (int $count) => new self($this->base, implode('/', array_slice($this->names, 0, $count))),
            count($this->names) > 1 ? range(1, count($this->names) - 1) : [],
        );
    }

    public function name(): string
    {
        return array_last($this->names);
    }

    /**
     * The folder it is in, which is the base folder for a single name.
     */
    public function folder(): string
    {
        return dirname($this->path);
    }

    /**
     * What is there, a link not followed. Null when nothing is.
     */
    public function kind(): ?EntryKind
    {
        $stat = Disk::look($this->path);

        return is_null($stat) ? null : EntryKind::ofMode($stat['mode']);
    }

    /**
     * Fail unless every folder between the base folder and this place is a folder, and none is a link.
     *
     * @throws TransferFailed
     */
    public function requireFolders(): void
    {
        foreach ($this->above() as $folder) {
            match ($folder->kind()) {
                EntryKind::FOLDER => null,
                EntryKind::LINK => throw new TransferFailed("“{$folder->name()}” is a link now, and nothing is read through a link."),
                default => throw new TransferFailed("The folder “{$folder->name()}” is not there any more."),
            };
        }
    }

    /**
     * Whether two folders are one and the same, or one is somewhere inside the other. They are told apart
     * by what the disk says they are, so another name for a folder makes no difference.
     */
    public static function overlap(string $one, string $other): bool
    {
        [$one, $other] = [realpath($one), realpath($other)];

        return $one !== false && $other !== false && (self::contains($one, $other) || self::contains($other, $one));
    }

    /**
     * Whether a path is a folder itself, or is somewhere inside it.
     */
    public static function holds(string $folder, string $path): bool
    {
        [$folder, $path] = [realpath($folder), realpath($path)];

        return $folder !== false && $path !== false && self::contains($folder, $path);
    }

    private static function contains(string $folder, string $path): bool
    {
        $wanted = Disk::look($folder);

        while (true) {
            $stat = Disk::look($path);

            if (! is_null($wanted) && ! is_null($stat) && [$stat['dev'], $stat['ino']] === [$wanted['dev'], $wanted['ino']]) {
                return true;
            }

            if (dirname($path) === $path) {
                return false;
            }

            $path = dirname($path);
        }
    }
}
