<?php

namespace App\Workspace;

use Voyager\Contracts\IOPools\LoopResources\Timer;

/**
 * What the keeper of records knows of one open text comparison.
 */
class KeptText
{
    /** @var array<string, string> The file with the record of a side, by the side's name. */
    public array $files = [];

    /** @var array<string, array> What told the text of a side apart when it was written down or discarded. */
    public array $known = [];

    /** When a record was written last, in nanoseconds of the machine's clock. */
    public ?int $writtenAt = null;

    /** The next look at whether there is something to write, while a side has unsaved text. */
    public ?Timer $next = null;

    /** Whether the user was told that nothing can be written. */
    public bool $hasFailed = false;

    /**
     * @param  int  $number  Tells its records from those of other comparisons.
     */
    public function __construct(
        public readonly TextComparison $text,
        public readonly int $number,
    ) {}
}
