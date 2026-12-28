<?php

namespace App\Drawing;

/**
 * A part of the folder view a point can be in.
 */
enum Part
{
    /** A column's header. */
    case HEADER;

    /** The edge between two column headers, which is dragged to change the width of the one on its right. */
    case EDGE;

    /** A place in the headers that belongs to no column. */
    case BLANK_HEADER;

    /** The rows, whether or not there is one at that height. */
    case ROWS;
}
