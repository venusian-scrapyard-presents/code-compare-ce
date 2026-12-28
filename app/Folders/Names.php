<?php

namespace App\Folders;

use Normalizer;

/**
 * The forms of a file name that pairing, filtering and sorting compare.
 */
class Names
{
    /**
     * The name without its letter case. A name that is not valid text keeps every byte that is not
     * a plain letter, so two different names never become the same one.
     */
    public static function withoutCase(string $name): string
    {
        return mb_check_encoding($name, 'UTF-8')
            ? mb_convert_case($name, MB_CASE_UPPER_SIMPLE, 'UTF-8')
            : strtoupper($name);
    }

    /**
     * The name with letters and their accents composed, so that equivalent Unicode forms agree.
     */
    public static function composed(string $name): string
    {
        return Normalizer::normalize($name, Normalizer::FORM_C) ?: $name;
    }

    /**
     * The name without its extension. A leading dot does not begin an extension.
     */
    public static function withoutExtension(string $name): string
    {
        $dot = strrpos($name, '.');

        return $dot ? substr($name, 0, $dot) : $name;
    }
}
