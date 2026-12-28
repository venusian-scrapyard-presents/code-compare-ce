<?php

namespace App\Workspace;

/**
 * What a drag over a text selects by, which the press it began with decides.
 */
enum TextUnit
{
    case CHARACTERS;
    case WORDS;
    case ROWS;
    case SECTIONS;
}
