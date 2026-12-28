<?php

namespace App\Folders\Contents;

use App\Folders\ContentResult;
use App\Folders\Elapsed;
use Stringable;

/**
 * What a run came to: how many pairs had each result, and how long it took. As a string it is the
 * sentence to show.
 */
readonly class Summary implements Stringable
{
    /**
     * @param  array<string, int>  $counts  How many pairs ended with each content result, by its name.
     * @param  int  $total  How many pairs the run set out to compare.
     * @param  float  $seconds  From the start of the run to its end, reading folders included.
     */
    public function __construct(
        public Method $method,
        private array $counts,
        public int $total,
        public float $seconds,
        public bool $wasCancelled,
    ) {}

    public function count(ContentResult $result): int
    {
        return $this->counts[$result->name] ?? 0;
    }

    public function compared(): int
    {
        return array_sum($this->counts);
    }

    public function same(): int
    {
        return $this->count(ContentResult::BINARY_SAME) + $this->count(ContentResult::RULES_SAME);
    }

    public function unimportant(): int
    {
        return $this->count(ContentResult::UNIMPORTANT_DIFFERENCES);
    }

    public function different(): int
    {
        return $this->count(ContentResult::BINARY_DIFFERENT) + $this->count(ContentResult::IMPORTANT_DIFFERENCES);
    }

    /**
     * Pairs that ended without a result: they could not be compared, or changed meanwhile.
     */
    public function errors(): int
    {
        return $this->count(ContentResult::NOT_COMPARABLE) + $this->count(ContentResult::NOT_COMPARED);
    }

    /**
     * How the run ended, in a line: how many pairs were compared, how many could not be, and the time.
     */
    public function line(): string
    {
        $total = number_format($this->total).($this->total === 1 ? ' item' : ' items');
        $failed = $this->errors() === 0 ? '' : ' '.number_format($this->errors()).' could not be compared.';
        $compared = number_format($this->compared() - $this->errors());

        return match (true) {
            $this->wasCancelled && $this->total === 0 => 'Stopped before anything was compared.',
            $this->wasCancelled => "Stopped after {$this->time()}. Compared {$compared} of {$total}.{$failed}",
            $this->total === 0 => 'There was nothing to compare.',
            $failed === '' => "Successfully compared {$compared}".($this->compared() === 1 ? ' item' : ' items').". Completed in {$this->time()}.",
            default => "Compared {$compared} of {$total}.{$failed} Completed in {$this->time()}.",
        };
    }

    private function time(): string
    {
        return Elapsed::line($this->seconds);
    }

    public function __toString(): string
    {
        $groups = [
            number_format($this->same()).' same',
            ...($this->method === Method::RULES ? [number_format($this->unimportant()).' unimportant'] : []),
            number_format($this->different()).' different',
            number_format($this->errors()).($this->errors() === 1 ? ' error' : ' errors'),
        ];

        return number_format($this->compared())
            .($this->wasCancelled ? ' of '.number_format($this->total) : '')
            .' compared: '.implode(', ', $groups).' in '.$this->duration();
    }

    private function duration(): string
    {
        $seconds = round($this->seconds, 1);

        return $seconds < 60
            ? number_format($seconds, 1).' s'
            : intdiv((int) $seconds, 60).' min '.((int) $seconds % 60).' s';
    }
}
