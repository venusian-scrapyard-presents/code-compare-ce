<?php

namespace App\Text;

/**
 * What a whole comparison found.
 */
enum ComparisonResult
{
    case SAME;
    case UNIMPORTANT_DIFFERENCES;
    case IMPORTANT_DIFFERENCES;
}
