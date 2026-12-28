<?php

namespace App\Text;

/**
 * An encoding a file can be read and written in. The value is its name, as shown and as given to
 * the converter.
 */
enum Encoding: string
{
    case UTF_8 = 'UTF-8';
    case UTF_16LE = 'UTF-16LE';
    case UTF_16BE = 'UTF-16BE';
    case WINDOWS_1252 = 'Windows-1252';
    case ISO_8859_1 = 'ISO-8859-1';
    case ISO_8859_2 = 'ISO-8859-2';
    case ISO_8859_15 = 'ISO-8859-15';
    case WINDOWS_1251 = 'Windows-1251';
    case WINDOWS_1254 = 'Windows-1254';
    case KOI8_R = 'KOI8-R';
    case SHIFT_JIS = 'CP932';
    case EUC_JP = 'EUC-JP';
    case GB18030 = 'GB18030';
    case BIG5 = 'BIG-5';
    case EUC_KR = 'EUC-KR';

    /**
     * The encoding with a name in common use, or null when it is not one of these.
     */
    public static function named(string $name): ?self
    {
        return array_find(self::cases(), fn (self $encoding) => in_array(
            strtolower($name),
            array_map(strtolower(...), $encoding->names()),
            true,
        ));
    }

    /**
     * The name to show: what it is for, and its own name.
     */
    public function title(): string
    {
        return match ($this) {
            self::UTF_8 => 'Unicode (UTF-8)',
            self::UTF_16LE => 'Unicode (UTF-16LE)',
            self::UTF_16BE => 'Unicode (UTF-16BE)',
            self::WINDOWS_1252 => 'Western European (Windows-1252)',
            self::ISO_8859_1 => 'Western European (ISO-8859-1)',
            self::ISO_8859_2 => 'Central European (ISO-8859-2)',
            self::ISO_8859_15 => 'Western European (ISO-8859-15)',
            self::WINDOWS_1251 => 'Cyrillic (Windows-1251)',
            self::WINDOWS_1254 => 'Turkish (Windows-1254)',
            self::KOI8_R => 'Cyrillic (KOI8-R)',
            self::SHIFT_JIS => 'Japanese (Shift JIS)',
            self::EUC_JP => 'Japanese (EUC-JP)',
            self::GB18030 => 'Chinese Simplified (GB18030)',
            self::BIG5 => 'Chinese Traditional (Big5)',
            self::EUC_KR => 'Korean (EUC-KR)',
        };
    }

    public function isUtf16(): bool
    {
        return $this === self::UTF_16LE || $this === self::UTF_16BE;
    }

    /**
     * The bytes that mark a file as being in this encoding, or nothing when it has no such mark.
     */
    public function byteOrderMark(): string
    {
        return match ($this) {
            self::UTF_8 => "\xEF\xBB\xBF",
            self::UTF_16LE => "\xFF\xFE",
            self::UTF_16BE => "\xFE\xFF",
            default => '',
        };
    }

    /**
     * The bytes as UTF-8 text. What cannot be decoded becomes U+FFFD.
     */
    public function decode(string $bytes): string
    {
        if ($this === self::UTF_8 && mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }

        $substitute = mb_substitute_character();
        mb_substitute_character(0xFFFD);

        try {
            return mb_convert_encoding($bytes, 'UTF-8', $this->value);
        } finally {
            mb_substitute_character($substitute);
        }
    }

    /**
     * UTF-8 text as bytes. Something else stands where the encoding cannot hold a character, so a
     * caller that must not lose one asks `holds()` first.
     */
    public function encode(string $text): string
    {
        return $this === self::UTF_8 ? $text : mb_convert_encoding($text, $this->value, 'UTF-8');
    }

    /**
     * Whether text comes back unchanged after being written in this encoding.
     */
    public function holds(string $text): bool
    {
        return $this === self::UTF_8 || $this->decode($this->encode($text)) === $text;
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return array_filter([$this->value, mb_preferred_mime_name($this->value), ...mb_encoding_aliases($this->value)]);
    }
}
