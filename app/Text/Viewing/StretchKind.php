<?php

namespace App\Text\Viewing;

/**
 * How a stretch of a line is shown.
 */
enum StretchKind
{
    /** Characters that are drawn, each as wide as the others. */
    case TEXT;

    /** One tab. */
    case TAB;

    /** One control character, which has no look of its own. */
    case CONTROL;
}
