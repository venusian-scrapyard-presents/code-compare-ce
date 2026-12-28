<?php

namespace App\Text\Editing;

use App\Text\Document;
use App\Text\Line;
use App\Text\ReadOnlyDocument;
use App\Text\Saving\FileChange;
use App\Text\Saving\FileWriter;
use App\Text\Saving\TextFile;
use LogicException;

/**
 * What an edited comparison keeps about one side besides its text: its file, whether it may be
 * edited, which lines were, and whether the text is what the file holds.
 */
class EditedSide
{
    public readonly LineMarks $marks;

    public bool $allowsEditing = true;

    /** Stands for the text as it is now. An undo brings the number back along with the text. */
    public int $revision = 0;

    /** How often the side was saved. */
    public private(set) int $saves = 0;

    private int $savedRevision = 0;

    private bool $isGone = false;

    private bool $canBeWritten;

    public function __construct(
        public private(set) TextFile $file,
        Document $document,
    ) {
        $this->marks = new LineMarks($document->lines());
        $this->canBeWritten = self::isWritable($file);
    }

    /**
     * Say where the file is to be, for a side that has none and no place for one.
     */
    public function placeAt(string $path): void
    {
        if ($this->file->path !== '') {
            throw new LogicException("The side has a file already, [{$this->file->path}].");
        }

        $this->file = new TextFile($path, null, $this->file->chosen);
        $this->canBeWritten = self::isWritable($this->file);
    }

    /**
     * The text is not what the file holds, although nothing was edited here.
     *
     * @param  list<Line>  $lines  Those of its lines that the file does not have.
     */
    public function markUnsaved(array $lines): void
    {
        $this->marks->made($lines);

        // No text has this number, so neither an edit nor an undo comes to a saved one.
        $this->savedRevision = -1;
    }

    /**
     * Why the side cannot be edited, or null when it can.
     */
    public function refusal(Document $document): ?ReadOnlyDocument
    {
        return match (true) {
            $document->isReadOnly() => ReadOnlyDocument::damagedAt($document->firstDamagedLine, $document->encoding),
            ! $this->canBeWritten => ReadOnlyDocument::placeNotWritable($this->file->path),
            ! $this->allowsEditing => ReadOnlyDocument::turnedOff($this->file->path),
            default => null,
        };
    }

    /**
     * Whether there is something to save: the text is not the saved one, or its file is gone.
     */
    public function isModified(): bool
    {
        return $this->revision !== $this->savedRevision || $this->isGone;
    }

    /**
     * Look at the file on disk again.
     */
    public function checkFile(): FileChange
    {
        $change = $this->file->change();
        $this->isGone = $change === FileChange::GONE;

        return $change;
    }

    /**
     * The text was written to a file, which is the side's file from now on.
     */
    public function saved(TextFile $file, Document $document): void
    {
        $this->file = $file;
        $this->saves++;
        $this->savedRevision = $this->revision;
        $this->isGone = false;
        $this->canBeWritten = self::isWritable($file);
        $this->marks->saved($document->lines());
    }

    /**
     * A text with no place yet can be written: the user is asked for one when it is saved.
     */
    private static function isWritable(TextFile $file): bool
    {
        return $file->path === '' || FileWriter::canWrite($file->path);
    }
}
