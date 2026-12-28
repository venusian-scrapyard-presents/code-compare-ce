<?php

namespace App\Workspace;

use App\Text\Side;

/**
 * What a text comparison has done for it away from the window. The value says so while it lasts.
 */
enum TextWork: string
{
    /** Read both files from disk and compare them. */
    case READ = 'Reading and comparing the files…';

    /** Align the two texts again as they are now. */
    case RECOMPARE = 'Comparing the files…';

    /** Align the rows of what was just pasted. */
    case ALIGN_PASTE = 'Comparing the pasted lines…';

    /** Read one side from disk again. The other keeps its text. */
    case RELOAD_LEFT = 'Reading the left file…';
    case RELOAD_RIGHT = 'Reading the right file…';

    public static function reload(Side $side): self
    {
        return $side === Side::LEFT ? self::RELOAD_LEFT : self::RELOAD_RIGHT;
    }
}
