<?php

namespace App\Folders;

/**
 * What a folder knows of everything beneath it: how many of each status, and the bytes on each side.
 */
class Totals
{
    /** @var array<int, int> How many of each status, by the status's value. */
    public array $statuses = [0, 0, 0, 0, 0, 0, 0];

    /** @var array<int, int> How many of those are folders that were read and hold nothing. */
    public array $empty = [0, 0, 0, 0, 0, 0, 0];

    /** @var array{int, int} Bytes in files, left and right. */
    public array $sizes = [0, 0];

    /** @var array{int, int} Folders whose size is not known, left and right. */
    public array $unsized = [0, 0];

    public function add(self $other): void
    {
        $this->combine($other, 1);
    }

    /**
     * Exchange what one child used to add for what it adds now.
     */
    public function replace(self $before, self $after): void
    {
        $this->combine($before, -1);
        $this->combine($after, 1);
    }

    public function hasStatuses(): bool
    {
        return array_sum($this->statuses) > 0;
    }

    private function combine(self $other, int $sign): void
    {
        foreach ($other->statuses as $status => $count) {
            $this->statuses[$status] += $sign * $count;
            $this->empty[$status] += $sign * $other->empty[$status];
        }

        foreach ([0, 1] as $side) {
            $this->sizes[$side] += $sign * $other->sizes[$side];
            $this->unsized[$side] += $sign * $other->unsized[$side];
        }
    }
}
