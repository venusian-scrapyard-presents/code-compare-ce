<?php

namespace App\Workspace;

/**
 * How the tab of a text comparison is shown, apart from what its session remembers.
 */
readonly class TextDisplay
{
    /**
     * @param  bool  $context  Shows some rows around each difference, while only differences are shown.
     * @param  int  $contextRows  How many, on each side.
     * @param  bool  $whitespace  Shows spaces, tabs and line endings.
     * @param  bool  $lineNumbers  Shows the numbers of the lines.
     * @param  bool  $thumbnail  Shows the whole comparison in miniature.
     * @param  bool  $thumbnailScrolls  Gives every row a place of its own in the thumbnail, which then may
     *                                  not fit and scrolls.
     * @param  bool  $hiddenCounts  Says at each bar how many rows it hides.
     * @param  bool  $fullEdit  Selects characters. Whole lines are selected otherwise.
     * @param  bool  $details  Shows the two lines of the caret's row under each other, below both sides.
     */
    public function __construct(
        public bool $context = false,
        public int $contextRows = 3,
        public bool $whitespace = false,
        public bool $lineNumbers = false,
        public bool $thumbnail = true,
        public bool $thumbnailScrolls = false,
        public bool $hiddenCounts = true,
        public bool $fullEdit = true,
        public bool $details = true,
    ) {}

    /**
     * A copy with the named parts changed.
     */
    public function with(bool|int ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
