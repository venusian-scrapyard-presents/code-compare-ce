<?php

namespace App\Folders\Runs;

/**
 * Where a run that works through the items of a plan stands.
 */
enum Stage
{
    case NOT_STARTED;

    case WORKING;

    /** Nothing more is begun, and what is under way is brought to its end. */
    case STOPPING;

    /** What the work left behind is being removed: after a move, the folders it emptied. */
    case CLEARING;

    case OVER;
}
