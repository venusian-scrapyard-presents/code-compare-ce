<?php

namespace App\Workspace\Forms;

use App\Text\Side;

/**
 * A line to go to, as a person types it: its number, or its number and a column with a colon between.
 */
class GoToForm implements Form
{
    /**
     * @param  array<string, int>  $lines  How many lines each side has, by its name.
     * @param  Side  $side  The side it begins with.
     * @param  string  $typed  What it begins with.
     */
    public function __construct(
        private readonly array $lines,
        public Side $side,
        public string $typed = '',
    ) {}

    /**
     * The line and the column, both counted from 1. Without a column it is the first. Null when it is no place.
     *
     * @return array{int, int}|null
     */
    public function place(): ?array
    {
        if (preg_match('/^\s*(\d{1,12})\s*(?::\s*(\d{1,9})\s*)?$/', $this->typed, $found) !== 1) {
            return null;
        }

        return [(int) $found[1], max(1, (int) ($found[2] ?? 1))];
    }

    public function problem(): ?string
    {
        if (trim($this->typed) === '') {
            return null;
        }

        $place = $this->place();
        $last = $this->lines[$this->side->name];

        return match (true) {
            is_null($place) => 'Type the number of a line, such as 120, or of a line and a column, such as 120:8.',
            $place[0] < 1 || $place[0] > $last => 'The '.strtolower($this->side->name).' side has '.($last === 1 ? 'one line.' : 'lines 1 to '.number_format($last).'.'),
            default => null,
        };
    }

    public function canStart(): bool
    {
        return trim($this->typed) !== '' && is_null($this->problem());
    }
}
