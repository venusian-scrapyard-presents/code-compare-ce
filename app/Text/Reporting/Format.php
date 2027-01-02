<?php

namespace App\Text\Reporting;

/**
 * What a report is written as.
 */
enum Format
{
    case HTML;
    case TEXT;

    public function title(): string
    {
        return match ($this) {
            self::HTML => 'Web page, both sides beside each other',
            self::TEXT => 'Plain text, one side under the other',
        };
    }

    public function extension(): string
    {
        return $this === self::HTML ? 'html' : 'txt';
    }
}
