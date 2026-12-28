<?php

namespace App\Text\Saving;

/**
 * What became of a side's file on disk since it was read or last saved.
 */
enum FileChange
{
    case NONE;
    case CHANGED;
    case GONE;
}
