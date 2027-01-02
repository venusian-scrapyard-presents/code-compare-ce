<?php

namespace App\Text\Keeping;

use App\Text\ReadFailed;

/**
 * The text of a file, kept apart from the file itself, which may change or go while it is open. A short text is
 * held in memory. A long one is in a temporary file that only the user can read, and is read from there a piece
 * at a time.
 *
 * The temporary file goes with the copy that owns it. A worker that made one and hands it over calls `giveAway()`,
 * and the copy that comes out on the other side owns it from then on. Any other copy of it only reads.
 */
class PrivateCopy
{
    /** @var resource|null */
    private $file = null;

    private bool $isGivenAway = false;

    private function __construct(
        private ?string $text,
        private readonly int $most,
        private ?string $path = null,
        private int $length = 0,
        private bool $isOwner = false,
    ) {}

    /**
     * One with nothing in it yet.
     *
     * @param  int  $most  The longest text that is held in memory, in bytes.
     */
    public static function begin(int $most = 4 << 20): self
    {
        return new self('', $most);
    }

    /**
     * @throws ReadFailed when the temporary file cannot be written
     */
    public static function of(string $text, int $most = 4 << 20): self
    {
        $copy = self::begin($most);
        $copy->add($text);

        return $copy;
    }

    /**
     * Add to the text at its end, as it is read.
     *
     * @throws ReadFailed when the temporary file cannot be written
     */
    public function add(string $text): void
    {
        $this->length += strlen($text);

        if (! is_null($this->text) && $this->length <= $this->most) {
            $this->text .= $text;

            return;
        }

        if (! is_null($this->text)) {
            $this->path = @tempnam(sys_get_temp_dir(), self::prefix()) ?: throw ReadFailed::noRoom();
            $this->isOwner = true;
            $this->file = @fopen($this->path, 'r+b') ?: throw ReadFailed::noRoom();
            flock($this->file, LOCK_SH);
            [$text, $this->text] = [$this->text.$text, null];
        }

        fseek($this->file, 0, SEEK_END);

        if (@fwrite($this->file, $text) !== strlen($text) || ! fflush($this->file)) {
            throw ReadFailed::noRoom();
        }
    }

    /**
     * Remove the temporary files that an app left behind which was ended before it could. One that is in use is
     * locked, and one that is being made is young.
     */
    public static function sweep(int $now, int $staleAfter = 3_600): void
    {
        foreach (glob(sys_get_temp_dir().'/'.self::prefix().'*') ?: [] as $path) {
            if (! is_file($path) || $now - (int) @filemtime($path) < $staleAfter || ($file = @fopen($path, 'r')) === false) {
                continue;
            }

            if (flock($file, LOCK_EX | LOCK_NB)) {
                @unlink($path);
            }

            fclose($file);
        }
    }

    private static function prefix(): string
    {
        return 'codecompare-text-';
    }

    public function length(): int
    {
        return $this->length;
    }

    /**
     * A piece of the text.
     *
     * @throws ReadFailed when the temporary file is gone
     */
    public function read(int $from, int $length): string
    {
        if (! is_null($this->text)) {
            return substr($this->text, $from, $length);
        }

        if ($length === 0) {
            return '';
        }

        fseek($this->opened(), $from);
        $piece = stream_get_contents($this->file, $length);

        return strlen((string) $piece) === $length ? $piece : throw ReadFailed::noRoom();
    }

    /**
     * Have whoever takes this over from here own the temporary file.
     */
    public function giveAway(): void
    {
        [$this->isGivenAway, $this->isOwner] = [$this->isOwner || $this->isGivenAway, false];
    }

    /**
     * @return resource
     */
    private function opened()
    {
        if (is_null($this->file)) {
            $this->file = @fopen($this->path, 'r') ?: throw ReadFailed::noRoom();
            flock($this->file, LOCK_SH);
        }

        return $this->file;
    }

    public function __serialize(): array
    {
        return [$this->text, $this->most, $this->path, $this->length, $this->isGivenAway];
    }

    public function __unserialize(array $data): void
    {
        [$this->text, $this->most, $this->path, $this->length, $this->isOwner] = $data;

        // Held open from now on, so that no other run of the app takes it for one that was left behind.
        if ($this->isOwner && is_file($this->path)) {
            $this->opened();
        }
    }

    public function __destruct()
    {
        is_null($this->file) || fclose($this->file);

        if ($this->isOwner && ! is_null($this->path)) {
            @unlink($this->path);
        }
    }

    private function __clone() {}
}
