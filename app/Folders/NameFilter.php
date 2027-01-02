<?php

namespace App\Folders;

use Stringable;

/**
 * Decides by name what belongs in a comparison.
 *
 * It is written as masks separated by semicolons: `*.php` includes files, `src/` includes folders and
 * what is in them, and a leading `-` excludes instead. `p/f` is `f` directly in a folder `p`, `./f` is
 * `f` in the base folder only, and `.../f` is `f` at any depth. An excluded folder is not entered.
 */
class NameFilter implements Stringable
{
    private readonly ?string $includedFiles;

    private readonly ?string $excludedFiles;

    private readonly ?string $includedFolders;

    private readonly ?string $excludedFolders;

    /**
     * The masks of each list, without the `-` or closing `/` they have when written on one line.
     *
     * @param  list<string>  $includeFiles
     * @param  list<string>  $excludeFiles
     * @param  list<string>  $includeFolders
     * @param  list<string>  $excludeFolders
     */
    public function __construct(
        public readonly array $includeFiles = [],
        public readonly array $excludeFiles = [],
        public readonly array $includeFolders = [],
        public readonly array $excludeFolders = [],
    ) {
        $this->includedFiles = $this->compile($includeFiles);
        $this->excludedFiles = $this->compile($excludeFiles);
        $this->includedFolders = $this->compile($includeFolders);
        $this->excludedFolders = $this->compile($excludeFolders);
    }

    public static function parse(string $masks): self
    {
        $files = [[], []];
        $folders = [[], []];

        foreach (explode(';', $masks) as $mask) {
            $mask = trim($mask);
            $excludes = (int) str_starts_with($mask, '-');
            $mask = $excludes ? substr($mask, 1) : $mask;
            $name = rtrim($mask, '/');

            if ($name === '') {
                continue;
            }

            if ($name === $mask) {
                $files[$excludes][] = $name;
            } else {
                $folders[$excludes][] = $name;
            }
        }

        return new self($files[0], $files[1], $folders[0], $folders[1]);
    }

    /**
     * What a person typed as the filter. The Finder's own files are left out as well, unless they are named
     * in it.
     */
    public static function ofTyped(string $masks): self
    {
        $filter = self::parse($masks);

        if (in_array(self::finderFile(), [...$filter->includeFiles, ...$filter->excludeFiles], true)) {
            return $filter;
        }

        return new self(
            $filter->includeFiles === ['*.*'] ? [] : $filter->includeFiles,
            [...$filter->excludeFiles, self::finderFile()],
            $filter->includeFolders,
            $filter->excludeFolders,
        );
    }

    /**
     * The filter as a person types it, which is `*.*` when it leaves out nothing but the Finder's own files.
     */
    public function typed(): string
    {
        $masks = (string) new self(
            $this->includeFiles,
            array_diff($this->excludeFiles, [self::finderFile()]),
            $this->includeFolders,
            $this->excludeFolders,
        );
        $leavesNothingOut = ! $this->includeFiles && ! in_array(self::finderFile(), $this->excludeFiles, true);

        return implode(';', array_filter([$leavesNothingOut ? '*.*;'.self::finderFile() : '', $masks])) ?: '*.*';
    }

    private static function finderFile(): string
    {
        return '.DS_Store';
    }

    /**
     * A copy that leaves out more.
     *
     * @param  list<string>  $files  Masks for files.
     * @param  list<string>  $folders  Masks for folders.
     */
    public function excluding(array $files, array $folders): self
    {
        return new self(
            $this->includeFiles,
            array_values(array_unique([...$this->excludeFiles, ...$files])),
            $this->includeFolders,
            array_values(array_unique([...$this->excludeFolders, ...$folders])),
        );
    }

    /**
     * Whether a name is that of the file the Finder keeps in a folder for itself.
     */
    public static function isFindersOwn(string $name): bool
    {
        return $name === self::finderFile();
    }

    public function __toString(): string
    {
        return implode(';', [
            ...$this->includeFiles,
            ...array_map(fn (string $mask) => "-{$mask}", $this->excludeFiles),
            ...array_map(fn (string $mask) => "{$mask}/", $this->includeFolders),
            ...array_map(fn (string $mask) => "-{$mask}/", $this->excludeFolders),
        ]);
    }

    /**
     * What the filter says of the base folder itself, from which every other verdict follows.
     */
    public function ofBase(): FilterVerdict
    {
        return is_null($this->includedFolders) ? FilterVerdict::INCLUDED : FilterVerdict::DEPENDS;
    }

    /**
     * @param  string  $path  From the base folder, with `/` between names.
     * @param  FilterVerdict  $parent  What the filter said of the folder that holds it.
     */
    public function ofFolder(string $path, FilterVerdict $parent, bool $caseSensitive): FilterVerdict
    {
        return match (true) {
            $parent === FilterVerdict::EXCLUDED,
            $this->matches($this->excludedFolders, $path, $caseSensitive) => FilterVerdict::EXCLUDED,
            $parent === FilterVerdict::INCLUDED,
            $this->matches($this->includedFolders, $path, $caseSensitive) => FilterVerdict::INCLUDED,
            default => FilterVerdict::DEPENDS,
        };
    }

    /**
     * The verdict on anything that is not a folder.
     *
     * @param  string  $path  From the base folder, with `/` between names.
     * @param  FilterVerdict  $parent  What the filter said of the folder that holds it.
     */
    public function ofFile(string $path, FilterVerdict $parent, bool $caseSensitive): FilterVerdict
    {
        $included = $parent === FilterVerdict::INCLUDED
            && (is_null($this->includedFiles) || $this->matches($this->includedFiles, $path, $caseSensitive))
            && ! $this->matches($this->excludedFiles, $path, $caseSensitive);

        return $included ? FilterVerdict::INCLUDED : FilterVerdict::EXCLUDED;
    }

    private function matches(?string $pattern, string $path, bool $caseSensitive): bool
    {
        if (is_null($pattern)) {
            return false;
        }

        $asText = mb_check_encoding($path, 'UTF-8') ? 'u' : '';

        return preg_match($pattern.'Ds'.$asText.($caseSensitive ? '' : 'i'), Names::composed($path)) === 1;
    }

    /**
     * One pattern, without its flags, for a whole list of masks; null for an empty list.
     *
     * @param  list<string>  $masks
     */
    private function compile(array $masks): ?string
    {
        return $masks ? '~^(?:'.implode('|', array_map($this->compileMask(...), $masks)).')$~' : null;
    }

    private function compileMask(string $mask): string
    {
        $names = explode('/', Names::composed(mb_scrub($mask, 'UTF-8')));
        $last = array_pop($names);
        $anyDepth = '(?:[^/]+/)*';
        $pattern = $anyDepth;

        if (($names[0] ?? null) === '.') {
            array_shift($names);
            $pattern = '';
        }

        foreach ($names as $name) {
            $pattern .= $name === '...' ? $anyDepth : $this->compileName($name).'/';
        }

        return $pattern.$this->compileName($last);
    }

    private function compileName(string $name): string
    {
        if ($name === '*.*') {
            return '[^/]+';
        }

        if ($name === '*.') {
            return '\.?[^/.]+';
        }

        return preg_replace_callback('~\[(!?)([^]]+)]|.~su', fn (array $part) => match (true) {
            isset($part[2]) => $part[1] === '!'
                ? '[^/'.$this->compileSet($part[2]).']'
                : '['.$this->compileSet($part[2]).']',
            $part[0] === '*' => '[^/]*',
            $part[0] === '?' => '[^/]',
            default => preg_quote($part[0], '~'),
        }, $name);
    }

    /**
     * The characters and ranges between brackets. A range written backwards means the same range.
     */
    private function compileSet(string $set): string
    {
        return preg_replace_callback('~(.)-(.)|.~su', function (array $part) {
            if (! isset($part[2])) {
                return preg_quote($part[0], '~');
            }

            $ends = [$part[1], $part[2]];
            sort($ends, SORT_STRING);

            return preg_quote($ends[0], '~').'-'.preg_quote($ends[1], '~');
        }, $set);
    }
}
