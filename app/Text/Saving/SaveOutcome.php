<?php

namespace App\Text\Saving;

/**
 * What came of asking for a save. Nothing was written unless it says so. The two questions are for
 * the user, and saving again with the question named as confirmed goes ahead.
 */
enum SaveOutcome
{
    case SAVED;

    /** The file holds this text already. */
    case NOT_MODIFIED;

    /** Something else wrote the file since it was read or last saved. */
    case CHANGED_ON_DISK;

    /** The file is marked as one not to write to. */
    case WRITE_PROTECTED;
}
