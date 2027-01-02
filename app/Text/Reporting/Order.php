<?php

namespace App\Text\Reporting;

use App\Text\Settings;

/**
 * A report to be written. It is plain data, so a worker can be handed it.
 */
readonly class Order
{
    /**
     * @param  list<array{string, string}>  $pairs  The full paths of the two files of each pair.
     * @param  string  $path  Where the report goes.
     */
    public function __construct(
        public array $pairs,
        public string $path,
        public Format $format = Format::HTML,
        public Extent $extent = Extent::CONTEXT,
        public Settings $settings = new Settings,
    ) {}
}
