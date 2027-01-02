<?php

namespace App\Workspace;

use App\Folders\ContentResult;
use App\Folders\Entry;
use App\Folders\Row;
use App\Folders\Side as FolderSide;
use App\Text\ComparisonResult;
use App\Text\Saving\FileStamp;
use App\Text\Side;

/**
 * Has the folder comparison look again at a file that was saved here. The folder it is in is read once
 * more. When both files there are the ones whose texts are open, the row also gets what comparing those
 * found, as if its contents had been compared.
 */
class SavedRows
{
    /** @var array<string, array{Tab, Row, list<FileStamp|null>, ContentResult|null, bool}> What waits for its folder to be read: the files as they are, what comparing them found, and whether the folder was read again already. */
    private array $waiting = [];

    public function __construct(private readonly Workspace $workspace)
    {
        $workspace->onChange(function (Change $change, Tab $tab): void {
            $this->heard($tab);
        });
    }

    /**
     * A side of a text comparison was saved.
     */
    public function saved(Tab $tab): void
    {
        $folders = $this->workspace->folderTabOf($tab);
        $row = $this->workspace->rowOf($tab);

        if (is_null($folders) || is_null($row)) {
            return;
        }

        $editing = $tab->content->editing;
        $isSwapped = ($folders->content->tree->placeOf($row, FolderSide::LEFT) ?? '') !== $tab->content->session->left;
        $stamps = array_map(
            fn (Side $side) => $editing->file($isSwapped ? $side->other() : $side)->stamp,
            Side::cases(),
        );
        $this->waiting["{$folders->id} {$row->id}"] = [$folders, $row, $stamps, $editing->unsavedSides() === [] ? $this->result($tab->content) : null, false];

        $folders->content->tree->refresh([$row]);
        $this->workspace->touch($folders);
    }

    private function heard(Tab $tab): void
    {
        foreach ($this->waiting as $key => [$folders, $row, $stamps, $result, $isAgain]) {
            if ($folders !== $tab) {
                continue;
            }

            $tree = $tab->content instanceof FolderComparison ? $tab->content->tree : null;

            if ($tree?->row($row->id) !== $row) {
                unset($this->waiting[$key]);
            } elseif (! $tree->isReading()) {
                unset($this->waiting[$key]);

                if ($this->holds($row->pair->left, $stamps[0]) && $this->holds($row->pair->right, $stamps[1])) {
                    if (! is_null($result) && $tree->record($row, $result)) {
                        $this->workspace->touch($tab);
                    }
                } elseif (! $isAgain) {
                    // The folder was being read already when the file was saved, so it is read once more.
                    $this->waiting[$key] = [$folders, $row, $stamps, $result, true];
                    $tree->refresh([$row]);
                    $this->workspace->touch($tab);
                }
            }
        }
    }

    /**
     * Whether a side of a row is the file a stamp was taken of, or has none when there was none.
     */
    private function holds(?Entry $entry, ?FileStamp $stamp): bool
    {
        return is_null($entry) || is_null($stamp)
            ? is_null($entry) && is_null($stamp)
            : $entry->size === $stamp->size && (int) floor($entry->modified ?? 0) === $stamp->modified;
    }

    private function result(TextComparison $text): ContentResult
    {
        $comparison = $text->editing->comparison;

        return match ($comparison->result()) {
            ComparisonResult::SAME => $comparison->left->hasBytesOf($comparison->right) ? ContentResult::BINARY_SAME : ContentResult::RULES_SAME,
            ComparisonResult::UNIMPORTANT_DIFFERENCES => ContentResult::UNIMPORTANT_DIFFERENCES,
            ComparisonResult::IMPORTANT_DIFFERENCES => ContentResult::IMPORTANT_DIFFERENCES,
        };
    }
}
