<?php

namespace App\Folders;

/**
 * How much is left out of a comparison when the user excludes a row.
 */
enum Reach
{
    /** What is at that place. */
    case PLACE;

    /** Everything of that name, wherever it is. */
    case NAME;

    /** Every file with the same extension. */
    case EXTENSION;

    /**
     * The masks that leave rows out, each once.
     *
     * @param  list<Row>  $rows
     * @return array{list<string>, list<string>} Those for files, and those for folders.
     */
    public function masks(array $rows): array
    {
        $masks = [[], []];

        foreach ($rows as $row) {
            foreach (Side::cases() as $side) {
                if (! is_null($path = $row->relativePath($side))) {
                    $masks[(int) $row->isFolder()][] = $this->mask($path, $row->isFolder());
                }
            }
        }

        return array_map(fn (array $some) => array_values(array_unique($some)), $masks);
    }

    /**
     * The extension of a file's name, or null when it has none.
     */
    public static function extension(string $name): ?string
    {
        $at = strrpos($name, '.');

        return $at === false || $at === 0 || $at === strlen($name) - 1 ? null : substr($name, $at + 1);
    }

    private function mask(string $path, bool $isFolder): string
    {
        $names = array_map(self::literal(...), explode('/', $path));
        $extension = $isFolder ? null : self::extension(basename($path));

        return match (true) {
            $this === self::PLACE => './'.implode('/', $names),
            $this === self::EXTENSION && ! is_null($extension) => '*.'.self::literal($extension),
            default => array_last($names),
        };
    }

    /**
     * A name as a mask that matches it. A semicolon, and a space at an end, would be lost in a written filter, so
     * any character is let in there.
     */
    private static function literal(string $name): string
    {
        return preg_replace(['/[*?\[]/', '/;|^\s|\s$/u'], ['[$0]', '?'], $name) ?? $name;
    }
}
