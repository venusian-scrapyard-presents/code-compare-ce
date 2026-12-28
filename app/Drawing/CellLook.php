<?php

namespace App\Drawing;

/**
 * How one side of a row looks. Colours are names in the palette.
 */
readonly class CellLook
{
    /**
     * @param  string|null  $name  Null where the row does not exist on this side.
     * @param  string|null  $spot  The colour of the spot that shows the status whatever the text's colour is.
     * @param  string|null  $error  Why the folder, or the target of the link, could not be read.
     */
    public function __construct(
        public string $background,
        public ?string $name = null,
        public string $nameColor = 'text',
        public ?string $spot = null,
        public ?Expander $expander = null,
        public ?Mark $mark = null,
        public string $size = '',
        public string $modified = '',
        public string $extraColor = 'text',
        public ?string $error = null,
    ) {}
}
