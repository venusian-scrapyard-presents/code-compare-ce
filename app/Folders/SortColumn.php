<?php

namespace App\Folders;

/**
 * A column the rows can be sorted by.
 */
enum SortColumn
{
    case NAME;
    case SIZE;
    case MODIFIED;
}
