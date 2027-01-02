<?php

namespace App\Workspace;

/**
 * The dialogs of the folder comparison that are filled in as a form. Each is the name of its view.
 */
enum FolderDialog: string
{
    case RENAME = 'rename-items';
    case PERMISSIONS = 'change-attributes';
    case TOUCH = 'touch-items';
    case EXCLUDE = 'exclude-items';
    case NEW_FOLDER = 'new-folder';
    case TO_FOLDER = 'transfer-to-folder';
    case REPORT = 'report-files';
    case SYNCHRONIZE = 'synchronize';
}
