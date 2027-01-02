<?php

namespace App\Text\Alignment;

/**
 * The number of every key text met so far, shared by both sides of a comparison.
 */
class KeyNumbers
{
    /** @var array<string|int, int> */
    private array $numbers = [];

    public function of(string $key): int
    {
        return $this->numbers[$key] ??= count($this->numbers);
    }
}
