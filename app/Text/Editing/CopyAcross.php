<?php

namespace App\Text\Editing;

use App\Text\Comparison;
use App\Text\Line;
use App\Text\LineEnding;
use App\Text\Side;

/**
 * Copies rows from one side to the other. The rows of the target become those of the source: text
 * goes over text, a line goes in where the target has a gap, and a line opposite a gap is deleted,
 * which is how a deletion is merged. The rest of the alignment stays as it is.
 */
readonly class CopyAcross
{
    public function __construct(
        private Comparison $comparison,
    ) {}

    /**
     * What copying some rows comes to, or null when the target has the same already.
     *
     * @param  list<int>  $rows
     */
    public function change(Side $from, array $rows): ?Change
    {
        if ($rows === []) {
            return null;
        }

        $to = $from->other();
        $source = $this->comparison->document($from);
        $target = $this->comparison->document($to);

        $withLine = array_filter($rows, fn (int $row) => $this->comparison->row($row)->has($from));
        $lowest = $withLine === [] ? null : max($withLine);
        $draft = new Draft($this->comparison, min($rows), max($rows) - min($rows) + 1);

        foreach ($rows as $number) {
            $row = $this->comparison->row($number);

            $draft->put($number, $to, $row->has($from) ? $this->copyOf(
                $source->line($row->line($from)),
                $row->has($to) ? $target->line($row->line($to)) : null,
                $number === $lowest,
            ) : null);
        }

        return $draft->change();
    }

    /**
     * The target's line after the copy. It keeps its own ending; when line endings are compared the
     * ending is copied too, unless the source's line is the last of its file and has none. A line
     * left here without an ending gets the one of the target's style, unless it is the last.
     *
     * @param  bool  $isLowest  Whether no line is copied below it.
     */
    private function copyOf(Line $line, ?Line $over, bool $isLowest): Line
    {
        $staysLast = $isLowest && $over?->ending === LineEnding::NONE;
        $takesEnding = $this->comparison->settings->compareLineEndings && $line->ending !== LineEnding::NONE && ! $staysLast;
        $copy = new Line($line->text, $takesEnding ? $line->ending : $over?->ending ?? LineEnding::NONE);

        return ! is_null($over) && $over->equals($copy) ? $over : $copy;
    }
}
