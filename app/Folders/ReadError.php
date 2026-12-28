<?php

namespace App\Folders;

/**
 * Why a folder, or the target of a followed link, could not be read. The value is the sentence to show.
 */
enum ReadError: string
{
    case NOT_FOUND = 'The folder does not exist.';
    case NOT_A_FOLDER = 'This is not a folder.';
    case NOT_READABLE = 'The folder could not be opened.';
    case TARGET_NOT_FOUND = 'The target of the link does not exist.';
    case LEADS_BACK = 'The link leads back to a folder it is inside.';
}
