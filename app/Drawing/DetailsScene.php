<?php

namespace App\Drawing;

use App\Text\Comparison;
use App\Text\Side;
use App\Text\Viewing\Differences;

/**
 * What the strip below both sides shows at one moment: the two lines of the caret's row, the left above
 * the right and both from the same place, so that characters that are alike stand above each other.
 */
readonly class DetailsScene
{
    /**
     * @param  float  $across  How many points of both lines are scrolled away.
     * @param  TextCellLook|null  $left  The line, whose text is null on a gap. Null when there is no text at all.
     */
    public function __construct(
        public float $width,
        public float $height,
        public float $across = 0.0,
        public ?TextCellLook $left = null,
        public ?TextCellLook $right = null,
    ) {}

    /**
     * The scene of a row. Its marks are worked out if they are not known, as the row in the panes needs
     * them too.
     */
    public static function of(float $width, float $height, float $across, Comparison $comparison, Differences $differences, int $row): self
    {
        $marks = $differences->marks($row);

        return new self($width, $height, $across, ...array_map(
            fn (Side $side) => TextScene::line($side, $row, $comparison, $marks, hasWhitespace: true),
            Side::cases(),
        ));
    }

    public function on(Side $side): ?TextCellLook
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }
}
