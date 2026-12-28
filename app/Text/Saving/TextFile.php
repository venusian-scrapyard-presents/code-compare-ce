<?php

namespace App\Text\Saving;

use App\Text\Encoding;

/**
 * Where a side's text came from: the path, the file as it was found there, and the encoding the
 * user chose for it, if any.
 */
readonly class TextFile
{
    /**
     * @param  FileStamp|null  $stamp  Null when no file was there.
     * @param  Encoding|null  $chosen  Null when the encoding is the one the bytes show.
     */
    public function __construct(
        public string $path,
        public ?FileStamp $stamp,
        public ?Encoding $chosen = null,
    ) {}

    /**
     * Whether there has been no file, and is none at its place now.
     */
    public function isNew(): bool
    {
        return is_null($this->stamp) && is_null(FileStamp::of($this->path));
    }

    /**
     * The same file with another encoding chosen for it, or with none.
     */
    public function readAs(?Encoding $encoding): self
    {
        return new self($this->path, $this->stamp, $encoding);
    }

    /**
     * Look at the file again.
     */
    public function change(): FileChange
    {
        $now = FileStamp::of($this->path);

        return match (true) {
            is_null($now) => is_null($this->stamp) ? FileChange::NONE : FileChange::GONE,
            is_null($this->stamp) || ! $now->equals($this->stamp) => FileChange::CHANGED,
            default => FileChange::NONE,
        };
    }
}
