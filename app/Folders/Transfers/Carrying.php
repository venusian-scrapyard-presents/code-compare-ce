<?php

namespace App\Folders\Transfers;

use App\Folders\Side;
use App\Folders\Tree;

/**
 * What a run copies or moves, and between which two folders.
 */
interface Carrying
{
    public Tree $tree { get; }

    public Action $action { get; }

    /** The side it goes to, or null when that is a folder outside the comparison. */
    public ?Side $to { get; }

    /** @var list<Item> Each folder before what is in it. */
    public array $items { get; }

    /** Bytes in the files. */
    public int $bytes { get; }

    /**
     * The folder that everything is taken from, beneath which the items say where they are.
     */
    public function source(): string;

    /**
     * The folder that everything goes to.
     */
    public function target(): string;

    /**
     * What the target is called, such as `Right`.
     */
    public function destination(): string;
}
