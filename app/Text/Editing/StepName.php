<?php

namespace App\Text\Editing;

/**
 * What an undo step did. The value is its name in the menu, after Undo or Redo.
 */
enum StepName: string
{
    case INSERT = 'Insert';
    case DELETE = 'Delete';
    case DELETE_LINE = 'Delete Line';
    case DELETE_LINE_BEGIN = 'Delete Line Begin';
    case DELETE_LINE_END = 'Delete Line End';
    case CUT = 'Cut';
    case INDENT = 'Indent';
    case PASTE = 'Paste';
    case UNINDENT = 'Unindent';
    case INSERT_LINE_AFTER = 'Insert Line After';
    case INSERT_LINE_BEFORE = 'Insert Line Before';
    case INSERT_LINE_BREAK = 'Insert Line Break';
    case REPLACE = 'Replace';
    case REPLACE_ALL = 'Replace All';
    case COPY_TO_SIDE = 'Copy to Side';
}
