<?php

namespace App\Text\Editing;

/**
 * What editing did to a line, as the change bar and the thumbnail show it.
 */
enum EditState
{
    /** As it was read. */
    case UNCHANGED;

    /** Not what the file on disk holds: changed since the last save, or since it was read. */
    case EDITED;

    /** Edited, and written by the last save. */
    case SAVED;
}
