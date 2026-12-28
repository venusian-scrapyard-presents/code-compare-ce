<?php

namespace App\Workspace;

/**
 * What a tab shows.
 */
interface Content
{
    public function kind(): TabKind;

    public function title(): string;
}
