<?php

namespace App\Text\Recovery;

use App\Text\Comparison;
use App\Text\Document;
use App\Text\ReadFailed;
use App\Text\Saving\FileChange;
use App\Text\Saving\FileStamp;
use App\Text\Saving\TextFile;
use App\Text\Saving\TextPair;
use App\Text\Settings;
use App\Text\Side;

/**
 * A comparison to open with recovered text. It is plain data, so the reading can be done here or by a
 * worker.
 *
 * A side with a record has the text of that, over the file as it is on disk now. Nothing about that file
 * keeps the text from coming back: not that it is gone, nor that it cannot be read. Nothing is written.
 */
readonly class RecoverySource
{
    public function __construct(
        public string $leftPath,
        public string $rightPath,
        public ?Record $left,
        public ?Record $right,
        public Settings $settings = new Settings,
    ) {}

    public function read(): RecoveredPair
    {
        $began = hrtime(true);
        $files = $documents = $unsaved = $places = $notices = $locked = [];

        foreach (Side::cases() as $side) {
            $record = $side === Side::LEFT ? $this->left : $this->right;
            $path = $side === Side::LEFT ? $this->leftPath : $this->rightPath;

            if (is_null($record)) {
                [$files[], $documents[], $notice, $isLocked] = $this->readOther($path);
                $locked = $isLocked ? [...$locked, $side] : $locked;
                $places += end($files)->path === '' && $path !== '' ? [$side->name => $path] : [];
            } else {
                [$files[], $documents[], $unsaved[$side->name], $notice] = $this->readRecovered($record);
            }

            $notices[] = $notice;
        }

        return new RecoveredPair(
            new TextPair(Comparison::of(...$documents, settings: $this->settings), ...$files),
            array_filter($unsaved, fn (?array $lines) => ! is_null($lines)),
            $places,
            $locked,
            array_values(array_filter($notices, fn (?string $notice) => ! is_null($notice))),
            (hrtime(true) - $began) / 1e9,
        );
    }

    /**
     * A side that has a record.
     *
     * It keeps the stamp of the file that was edited. A file that something else has written since then
     * counts as changed, which a save asks about before it writes.
     *
     * @return array{TextFile, Document, list<int>|null, string|null} The third are the lines the file does
     *                                                                not have, or null when it holds the
     *                                                                very same text.
     */
    private function readRecovered(Record $record): array
    {
        $document = $record->document();
        $name = ($record->side === Side::LEFT ? 'The left file, “' : 'The right file, “').basename($record->path).'”,';
        $stamp = FileStamp::of($record->path);
        $onDisk = is_null($stamp) ? null : $this->onDisk($record);

        if (! is_null($onDisk) && $record->encoding->holds($record->text) && $onDisk->hasBytesOf($document)) {
            return [new TextFile($record->path, $stamp), $document, null, null];
        }

        $file = new TextFile($record->path, $record->stamp);
        $notice = match ($file->change()) {
            FileChange::NONE => null,
            FileChange::CHANGED => "{$name} has changed on disk since this text was typed. Saving asks before it replaces what is there now.",
            FileChange::GONE => "{$name} is no longer on disk. Saving makes the file again.",
        };

        return [$file, $document, $this->linesNotIn($onDisk, $document), $notice];
    }

    private function onDisk(Record $record): ?Document
    {
        try {
            return Document::read($record->path, $record->encoding);
        } catch (ReadFailed) {
            return null;
        }
    }

    /**
     * A side that had nothing unsaved. Without a file that can be read it is empty, and where there is
     * something at its path all the same, it cannot be edited: a save would write over that.
     *
     * @return array{TextFile, Document, string|null, bool}
     */
    private function readOther(string $path): array
    {
        // The stamp comes first: a file written while it is read then counts as changed.
        $file = new TextFile($path, $path === '' ? null : FileStamp::of($path));

        if ($file->isNew()) {
            return [new TextFile('', null), Document::fromBytes(''), $path === '' ? null : 'There is no file “'.basename($path).'” in '.dirname($path).'.', false];
        }

        try {
            return [$file, Document::read($path), null, false];
        } catch (ReadFailed $failure) {
            return [$file, Document::fromBytes(''), $failure->getMessage(), true];
        }
    }

    /**
     * @return list<int>
     */
    private function linesNotIn(?Document $file, Document $document): array
    {
        if (is_null($file)) {
            return range(0, count($document) - 1);
        }

        $numbers = [];

        foreach (Comparison::of($file, $document)->runs()->runs() as [, $count, $left, $right]) {
            for ($place = 0; $place < $count && ! is_null($right); $place++) {
                if (is_null($left) || ! $file->line($left + $place)->equals($document->line($right + $place))) {
                    $numbers[] = $right + $place;
                }
            }
        }

        return $numbers;
    }
}
