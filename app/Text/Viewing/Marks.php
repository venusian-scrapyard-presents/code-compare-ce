<?php

namespace App\Text\Viewing;

use App\Text\Difference;
use App\Text\Segment;
use App\Text\Side;

/**
 * Which stretches of the two lines of a row are differences, and where each piece that differs begins.
 */
readonly class Marks
{
    /**
     * @param  list<array{int, int, Difference}>  $left  Where each marked stretch of the left line starts and ends.
     * @param  list<array{int, int, Difference}>  $right
     * @param  list<array{int, int}>  $pieces  The position of each differing piece in the left line and
     *                                         in the right one. Where a side has nothing of a piece, it
     *                                         is the place the other side's text would go in.
     */
    private function __construct(
        private array $left = [],
        private array $right = [],
        private array $pieces = [],
    ) {}

    /**
     * @param  list<Segment>  $segments
     * @param  array{array{int, int}, array{int, int}}|null  $rest  Stretches of the two lines that were not
     *                                                               looked into, and are different.
     */
    public static function from(array $segments, bool $ignoringUnimportant = false, ?array $rest = null, Difference $strength = Difference::IMPORTANT): self
    {
        $stretches = [[], []];
        $pieces = [];
        $isInside = false;

        foreach ($segments as $segment) {
            $differs = $segment->difference === Difference::IMPORTANT
                || ($segment->difference === Difference::UNIMPORTANT && ! $ignoringUnimportant);

            if ($differs && ! $isInside) {
                $pieces[] = [$segment->leftStart, $segment->rightStart];
            }

            if ($differs) {
                $stretches[0] = self::extended($stretches[0], $segment->leftStart, $segment->leftEnd, $segment->difference);
                $stretches[1] = self::extended($stretches[1], $segment->rightStart, $segment->rightEnd, $segment->difference);
            }

            $isInside = $differs;
        }

        if (! is_null($rest)) {
            $pieces = $pieces ?: [[$rest[0][0], $rest[1][0]]];
            $stretches[0] = self::extended($stretches[0], $rest[0][0], $rest[0][1], $strength);
            $stretches[1] = self::extended($stretches[1], $rest[1][0], $rest[1][1], $strength);
        }

        return new self($stretches[0], $stretches[1], $pieces);
    }

    /**
     * @return list<array{int, int, Difference}> In the order of the line, none touching one of its own kind.
     */
    public function on(Side $side): array
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    /**
     * Where each differing piece begins on a side, in the order of the line.
     *
     * @return list<int>
     */
    public function pieces(Side $side): array
    {
        return array_values(array_unique(array_column($this->pieces, $side === Side::LEFT ? 0 : 1)));
    }

    /**
     * @param  list<array{int, int, Difference}>  $stretches
     * @return list<array{int, int, Difference}>
     */
    private static function extended(array $stretches, int $start, int $end, Difference $difference): array
    {
        $last = array_key_last($stretches);

        if ($start >= $end) {
            return $stretches;
        }

        if (! is_null($last) && $stretches[$last][1] === $start && $stretches[$last][2] === $difference) {
            $stretches[$last][1] = $end;
        } else {
            $stretches[] = [$start, $end, $difference];
        }

        return $stretches;
    }
}
