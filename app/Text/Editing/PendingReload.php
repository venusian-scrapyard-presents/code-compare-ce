<?php

namespace App\Text\Editing;

use App\Text\Comparison;
use App\Text\Document;
use App\Text\ReadFailed;
use App\Text\Saving\FileStamp;
use App\Text\Saving\TextFile;
use App\Text\Settings;
use App\Text\Side;

/**
 * One side waiting to be read from disk again and aligned with the other as it is now. It is plain
 * data, so `read()` can be called where it was made or by a worker. What it gives goes back to the
 * comparison's `applyReload()`.
 */
readonly class PendingReload
{
    /**
     * @param  TextFile  $file  The side's file, with the encoding chosen for it.
     * @param  Document  $other  The other side as it is now.
     * @param  int  $state  The state of the comparison when this was asked for.
     * @param  int  $saves  How often the side had been saved by then.
     */
    public function __construct(
        public Side $side,
        public TextFile $file,
        public Document $other,
        public Settings $settings,
        public int $state,
        public int $saves,
    ) {}

    /**
     * @throws ReadFailed
     */
    public function read(): FinishedReload
    {
        // The stamp comes first: a file written while it is read then counts as changed.
        $file = new TextFile($this->file->path, FileStamp::of($this->file->path), $this->file->chosen);
        $document = Document::read($file->path, $file->chosen);
        $comparison = $this->side === Side::LEFT
            ? Comparison::of($document, $this->other, $this->settings)
            : Comparison::of($this->other, $document, $this->settings);

        return new FinishedReload(
            $this->side,
            $file,
            $document,
            $comparison->runs(),
            $this->settings,
            $this->state,
            $this->saves,
        );
    }
}
