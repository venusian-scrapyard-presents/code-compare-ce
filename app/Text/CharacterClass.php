<?php

namespace App\Text;

/**
 * What a character is by its place in the line. Whitespace is space and tab only.
 */
enum CharacterClass
{
    /** A run that starts the line. In a line of nothing but whitespace that is all of it. */
    case LEADING_WHITESPACE;

    /** A run with other characters on both sides. */
    case EMBEDDED_WHITESPACE;

    /** A run that ends the line. */
    case TRAILING_WHITESPACE;

    case OTHER;
}
