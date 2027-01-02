<?php

namespace App\Sessions;

use App\Folders\Side;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One comparison: what is compared, how, and when it was last opened. A side that is not chosen yet,
 * or where a file does not exist, is an empty path.
 */
readonly class Session
{
    public string $left;

    public string $right;

    /**
     * @param  string|null  $name  Given by the user. Null for a session the app remembered by itself.
     */
    private function __construct(
        string $left,
        string $right,
        public FolderSettings|TextSettings $settings,
        public ?string $name = null,
        public ?DateTimeImmutable $openedAt = null,
    ) {
        $this->left = self::path($left);
        $this->right = self::path($right);
    }

    public static function folders(string $left, string $right, FolderSettings $settings = new FolderSettings): self
    {
        return new self($left, $right, $settings);
    }

    public static function text(string $left, string $right, TextSettings $settings = new TextSettings): self
    {
        return new self($left, $right, $settings);
    }

    /**
     * A path as sessions hold it: without a closing slash, so that a folder has one spelling.
     */
    public static function path(string $path): string
    {
        return rtrim($path, '/') ?: substr($path, 0, 1);
    }

    /**
     * A path as a person types it: with spaces around it, or a tilde for the home folder.
     */
    public static function typedPath(string $path): string
    {
        $path = trim($path);
        $home = getenv('HOME');

        if ($home !== false && ($path === '~' || str_starts_with($path, '~/'))) {
            $path = $home.substr($path, 1);
        }

        return self::path($path);
    }

    /**
     * What tells it from every other remembered session.
     */
    public function key(): string
    {
        return sha1(implode("\0", [$this->kind()->value, $this->left, $this->right, ...(array) $this->name]));
    }

    public function pathOn(Side $side): string
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    /**
     * A copy that compares something else on one side.
     */
    public function withPath(Side $side, string $path): self
    {
        return new self(
            $side === Side::LEFT ? $path : $this->left,
            $side === Side::RIGHT ? $path : $this->right,
            $this->settings,
            $this->name,
            $this->openedAt,
        );
    }

    /**
     * A copy with the two sides exchanged.
     */
    public function swapped(): self
    {
        return new self($this->right, $this->left, $this->settings, $this->name, $this->openedAt);
    }

    public function kind(): SessionKind
    {
        return $this->settings instanceof FolderSettings ? SessionKind::FOLDERS : SessionKind::TEXT;
    }

    /**
     * A copy with other settings or another name.
     */
    public function with(FolderSettings|TextSettings|null $settings = null, ?string $name = null): self
    {
        if (! is_null($settings) && $settings::class !== $this->settings::class) {
            throw new InvalidArgumentException('A session keeps the kind of settings it was made with.');
        }

        return new self($this->left, $this->right, $settings ?? $this->settings, $name ?? $this->name, $this->openedAt);
    }

    /**
     * A copy that was opened at a moment, now unless one is given.
     */
    public function opened(DateTimeImmutable $at = new DateTimeImmutable): self
    {
        return new self($this->left, $this->right, $this->settings, $this->name, $at);
    }

    /**
     * Whether a side is chosen.
     */
    public function hasSide(): bool
    {
        return $this->left !== '' || $this->right !== '';
    }

    /**
     * Whether both sides are chosen.
     */
    public function isComplete(): bool
    {
        return $this->left !== '' && $this->right !== '';
    }

    /**
     * Whether what is on one side is somewhere inside what is on the other.
     */
    public function isNested(): bool
    {
        $left = rtrim($this->left, '/').'/';
        $right = rtrim($this->right, '/').'/';

        return $this->isComplete() && $left !== $right && (str_starts_with($left, $right) || str_starts_with($right, $left));
    }

    /**
     * Whether another session compares the same two things on the same sides.
     */
    public function comparesLike(self $other): bool
    {
        return $this->kind() === $other->kind()
            && $this->left === $other->left
            && $this->right === $other->right;
    }

    /**
     * The name to show: the user's, or one made of the two folder or file names.
     */
    public function title(): string
    {
        if (! is_null($this->name)) {
            return $this->name;
        }

        $names = [self::lastName($this->left), self::lastName($this->right)];

        if (! $this->isComplete()) {
            return implode('', $names) ?: $this->kind()->title();
        }

        if ($names[0] === $names[1]) {
            $names = $this->withParents($names[0]);
        }

        return implode(' ↔ ', $names);
    }

    private static function lastName(string $path): string
    {
        return $path === '/' ? $path : array_last(explode('/', $path));
    }

    /**
     * Tell two equal names apart by the nearest folders above them that differ, if any do.
     *
     * @return array{string, string}
     */
    private function withParents(string $name): array
    {
        $left = array_reverse(explode('/', trim($this->left, '/')));
        $right = array_reverse(explode('/', trim($this->right, '/')));

        for ($level = 1; $level < max(count($left), count($right)); $level++) {
            $parents = [$left[$level] ?? '', $right[$level] ?? ''];

            if ($parents[0] !== $parents[1]) {
                $between = $level === 1 ? '/' : '/…/';

                return [$parents[0].$between.$name, $parents[1].$between.$name];
            }
        }

        return [$name, $name];
    }
}
