<?php

namespace App\Folders;

/**
 * When a folder is shown. One the name filter excludes never is, and one that has not been read may hold
 * anything.
 */
enum FolderDisplay
{
    /** Whatever the display filter shows. */
    case ALWAYS;

    /** When the display filter shows it, empty or not, or something in it. */
    case STRUCTURE;

    /** When it holds a file that the display filter shows. */
    case FILES;
}
