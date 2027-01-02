<?php

namespace App\Workspace;

/**
 * The dialogs of the text comparison that are filled in as a form. Each is the name of its view.
 */
enum TextDialog: string
{
    case FIND = 'find-text';
    case GO_TO = 'go-to-line';
    case RULES = 'text-rules';
}
