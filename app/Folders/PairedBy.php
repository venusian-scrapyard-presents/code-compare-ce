<?php

namespace App\Folders;

/**
 * The rule that put two entries on one row.
 */
enum PairedBy
{
    case NAME;
    case UNICODE_FORM;
    case NAME_WITHOUT_EXTENSION;
}
