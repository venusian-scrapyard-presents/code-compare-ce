<?php

namespace App\Text\Viewing;

/**
 * What a copy button would do to the other side.
 */
enum CopyMark
{
    /** Put lines in, or other text in lines that are there. */
    case COPY;

    /** The same, and take out lines that this side does not have. */
    case COPY_AND_REMOVE;

    /** Only take lines out. */
    case REMOVE;
}
