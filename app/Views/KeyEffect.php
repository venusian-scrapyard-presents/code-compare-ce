<?php

namespace App\Views;

/**
 * What a command of the keyboard came to, so that the view knows what to show again.
 */
enum KeyEffect
{
    /** Nothing that the view has to show: a command of the app was run, which says for itself what it changed. */
    case NOTHING;

    /** The caret, the current row or the selection may be elsewhere. */
    case MOVED;

    /** The text may be another. */
    case EDITED;
}
