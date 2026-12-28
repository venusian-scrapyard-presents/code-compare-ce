<?php

namespace App\Sessions;

/**
 * Which rows a text comparison shows.
 */
enum TextFilter
{
    case ALL;
    case DIFFERENCES;
    case SAME;
    case NONE;
}
