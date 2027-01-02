<?php

namespace App\Commands;

/**
 * Commands that belong together. Each group is a menu, titled with the value, in this order.
 */
enum Group: string
{
    case FILE = 'File';
    case EDIT = 'Edit';
    case SEARCH = 'Search';
    case VIEW = 'View';
    case ACTIONS = 'Actions';
    case WINDOW = 'Window';
}
