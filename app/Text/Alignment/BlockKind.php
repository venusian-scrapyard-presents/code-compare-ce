<?php

namespace App\Text\Alignment;

/**
 * What a block of an alignment holds: lines of both sides in pairs, or lines of one side with
 * nothing opposite.
 */
enum BlockKind
{
    case PAIRED;
    case LEFT_ONLY;
    case RIGHT_ONLY;
}
