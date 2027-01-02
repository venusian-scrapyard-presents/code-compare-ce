<?php

namespace App\Text\Editing;

use App\Text\Comparison;
use App\Text\Line;
use App\Text\LineComparer;
use App\Text\LineResult;
use App\Text\Side;

/**
 * Other text for any number of lines, wherever they are. Every line keeps its ending and its row, so however many
 * there are, making it and taking it back go over the texts once.
 */
readonly class Rewriting implements Undoable
{
    /**
     * @param  array<string, array<int, Line>>  $before  The lines by their number, in rising order, by the name of the side.
     * @param  array<string, array<int, Line>>  $after  The same lines with their other text.
     * @param  array<int, LineResult>  $resultsBefore  What their rows were, in rising order.
     * @param  array<int, LineResult>  $resultsAfter
     */
    private function __construct(
        private array $before,
        private array $after,
        private array $resultsBefore,
        private array $resultsAfter,
    ) {}

    /**
     * Give lines another text, and compare their rows again.
     *
     * @param  array<string, array<int, string>>  $texts  The other text of each line by its number, in rising order, by the name of the side.
     */
    public static function of(Comparison $comparison, array $texts): self
    {
        $before = $after = $rows = [];

        foreach (Side::cases() as $side) {
            [$before[$side->name], $after[$side->name]] = [[], []];

            foreach ($texts[$side->name] ?? [] as $number => $text) {
                $line = $comparison->document($side)->line($number);
                $before[$side->name][$number] = $line;
                $after[$side->name][$number] = new Line($text, $line->ending);
                $rows[$comparison->rowOf($side, $number)] = true;
            }
        }

        ksort($rows);
        $comparer = new LineComparer($comparison->settings);
        $was = $is = [];

        foreach (array_keys($rows) as $number) {
            $row = $comparison->row($number);
            $was[$number] = $row->result;
            $is[$number] = $comparer->compare(...array_map(fn (Side $side) => is_null($line = $row->line($side))
                ? null
                : $after[$side->name][$line] ?? $comparison->document($side)->line($line), Side::cases()));
        }

        return new self($before, $after, $was, $is);
    }

    public function side(Side $side): LineChange
    {
        return new LineChange(0, array_values($this->before[$side->name]), array_values($this->after[$side->name]));
    }

    public function touches(Side $side): bool
    {
        return $this->before[$side->name] !== [];
    }

    public function apply(Comparison $comparison): void
    {
        $this->put($comparison, $this->after, $this->resultsAfter);
    }

    public function revert(Comparison $comparison): void
    {
        $this->put($comparison, $this->before, $this->resultsBefore);
    }

    /**
     * @param  array<string, array<int, Line>>  $lines
     * @param  array<int, LineResult>  $results
     */
    private function put(Comparison $comparison, array $lines, array $results): void
    {
        foreach (Side::cases() as $side) {
            if ($this->touches($side)) {
                $comparison->document($side)->rewrite($lines[$side->name]);
            }
        }

        $comparison->judge($results);
    }
}
