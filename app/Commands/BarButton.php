<?php

namespace App\Commands;

/**
 * A button of a view's toolbar as it is at one moment.
 */
readonly class BarButton
{
    /**
     * @param  string  $key  What tells it from the other buttons of the bar, whatever its label is now.
     * @param  string  $id  The command it runs.
     * @param  string  $symbol  The name of its icon, which the look of each toolkit gives a picture.
     * @param  string  $hint  What it does, shown while the pointer rests on it.
     * @param  list<list<string>>  $menu  The commands in its menu. A line is drawn between the lists.
     * @param  bool  $hasArrow  Whether an arrow beside it opens the menu. Without one, the arrow does what the
     *                          button does.
     * @param  bool  $opensMenu  Whether the button opens the menu too, and runs no command itself.
     */
    public function __construct(
        public string $key,
        public string $id,
        public string $label,
        public string $symbol,
        public string $hint,
        public bool $isEnabled,
        public bool $isPressed,
        public array $menu = [],
        public bool $hasArrow = false,
        public bool $opensMenu = false,
    ) {}
}
