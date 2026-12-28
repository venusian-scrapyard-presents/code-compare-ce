<?php

namespace App\Folders;

/**
 * What the name filter says of one side of a row.
 */
enum FilterVerdict
{
    case INCLUDED;
    case EXCLUDED;

    /** A folder outside the included ones, which belongs only if something beneath it is included. */
    case DEPENDS;
}
