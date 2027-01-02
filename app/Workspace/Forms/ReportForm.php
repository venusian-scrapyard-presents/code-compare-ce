<?php

namespace App\Workspace\Forms;

use App\Text\Reporting\Extent;
use App\Text\Reporting\Format;

/**
 * What a report of some pairs of files is to be like.
 */
class ReportForm implements Form
{
    public Format $format = Format::HTML;

    public Extent $extent = Extent::CONTEXT;

    /**
     * @param  non-empty-list<array{string, string}>  $pairs  The full paths of the two files of each pair.
     */
    public function __construct(public readonly array $pairs) {}

    public function problem(): ?string
    {
        return null;
    }

    public function canStart(): bool
    {
        return true;
    }
}
