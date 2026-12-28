<?php

namespace App\Drawing;

/**
 * What stands before a folder's mark to open and close it.
 */
enum Expander
{
    case CLOSED;
    case OPEN;

    /** The folder is being read, or opens when it has been. */
    case BUSY;
}
