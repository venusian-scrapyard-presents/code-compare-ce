<?php

namespace App\Folders;

use SplQueue;

/**
 * The folders waiting to be read: first those the user asked for, then the background scan from the
 * top level down. A folder waits only once.
 */
class ReadQueue
{
    /** @var SplQueue<Row> */
    private SplQueue $asked;

    /** @var array<int, SplQueue<Row>> By level. */
    private array $background = [];

    /** @var array<int, bool> Whether each waiting folder was asked for, by row id. */
    private array $waiting = [];

    public function __construct()
    {
        $this->asked = new SplQueue;
    }

    /**
     * Read a folder before anything in the background, even if it was already waiting there.
     */
    public function ask(Row $row): void
    {
        if ($this->waiting[$row->id] ?? false) {
            return;
        }

        $this->waiting[$row->id] = true;
        $this->asked->enqueue($row);
    }

    /**
     * Read a folder when nothing nearer the top is waiting.
     */
    public function scan(Row $row): void
    {
        if (isset($this->waiting[$row->id])) {
            return;
        }

        $this->waiting[$row->id] = false;
        ($this->background[$row->level] ??= new SplQueue)->enqueue($row);
    }

    public function next(): ?Row
    {
        while (! $this->asked->isEmpty()) {
            if ($this->take($row = $this->asked->dequeue(), true)) {
                return $row;
            }
        }

        if ($this->background) {
            ksort($this->background);
        }

        foreach ($this->background as $level => $rows) {
            while (! $rows->isEmpty()) {
                if ($this->take($row = $rows->dequeue(), false)) {
                    return $row;
                }
            }

            unset($this->background[$level]);
        }

        return null;
    }

    public function remove(Row $row): void
    {
        unset($this->waiting[$row->id]);
    }

    public function clearBackground(): void
    {
        $this->background = [];
        $this->waiting = array_filter($this->waiting);
    }

    public function clear(): void
    {
        $this->asked = new SplQueue;
        $this->background = [];
        $this->waiting = [];
    }

    public function isEmpty(): bool
    {
        return ! $this->waiting;
    }

    /**
     * Claim a folder, unless it was removed or moved to the other queue since it was put here.
     */
    private function take(Row $row, bool $asked): bool
    {
        if (($this->waiting[$row->id] ?? null) !== $asked) {
            return false;
        }

        unset($this->waiting[$row->id]);

        return true;
    }
}
