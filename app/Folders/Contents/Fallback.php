<?php

namespace App\Folders\Contents;

/**
 * Why a rules-based comparison went by the bytes alone. The value is the sentence to show.
 */
enum Fallback: string
{
    case NOT_TEXT = 'Compared by bytes, because a file is not text.';
    case NOT_DECODABLE = 'Compared by bytes, because a file holds bytes its encoding cannot give a character.';
    case TOO_LARGE ='Compared by bytes, because a file is too large to compare as text.';
    case TOO_MANY_LINES = 'Compared by bytes, because the files have too many lines to compare as text.';
}
