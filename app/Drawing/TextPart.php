<?php

namespace App\Drawing;

/**
 * A part of the text view a point can be in.
 */
enum TextPart
{
    /** The lines of a side, whether or not there is one at that height. */
    case TEXT;

    /** What is beside them: brackets, numbers and what editing did. */
    case GUTTER;

    /** The strip between the two sides, which is dragged to share the width out. */
    case SPLITTER;
}
