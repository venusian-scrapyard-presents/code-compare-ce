<?php

namespace App\Text\Saving;

use App\Text\Comparison;
use App\Text\Document;
use App\Text\Encoding;
use App\Text\ReadFailed;
use App\Text\Settings;

/**
 * Which two files to read and how to compare them. It is plain data, so the reading can be done
 * here or by a worker.
 */
readonly class PairSource
{
    /**
     * @param  Encoding|null  $leftEncoding  An encoding the user chose, or null for the one the bytes show.
     * @param  Encoding|null  $rightEncoding  The same for the right side.
     * @param  int  $state  For a reload: the state of the edited comparison that asks for it.
     * @param  int  $saves  For a reload: how often its two sides had been saved by then, together.
     */
    public function __construct(
        public string $left,
        public string $right,
        public Settings $settings = new Settings,
        public ?Encoding $leftEncoding = null,
        public ?Encoding $rightEncoding = null,
        public int $state = 0,
        public int $saves = 0,
    ) {}

    /**
     * Read both files, align them and compare them.
     *
     * @throws ReadFailed
     */
    public function read(): TextPair
    {
        // The stamps come first: a file written while it is read then counts as changed.
        $left = new TextFile($this->left, FileStamp::of($this->left), $this->leftEncoding);
        $right = new TextFile($this->right, FileStamp::of($this->right), $this->rightEncoding);

        return new TextPair(Comparison::of(
            Document::read($this->left, $this->leftEncoding),
            Document::read($this->right, $this->rightEncoding),
            $this->settings,
        ), $left, $right, $this->state, $this->saves);
    }
}
