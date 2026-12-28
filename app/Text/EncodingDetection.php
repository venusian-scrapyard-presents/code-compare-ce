<?php

namespace App\Text;

/**
 * Finds the encoding of a file from its bytes. The first rule that answers decides.
 */
class EncodingDetection
{
    public static function detect(string $bytes): Encoding
    {
        return self::fromMark($bytes)
            ?? (strlen($bytes) < 4 ? Encoding::UTF_8 : null)
            ?? self::fromZeros(substr($bytes, 0, 65_536))
            ?? self::fromXmlDeclaration(substr($bytes, 0, 1_024))
            ?? (self::isAscii($bytes) || self::isUtf8($bytes) ? Encoding::UTF_8 : Encoding::WINDOWS_1252);
    }

    private static function fromMark(string $bytes): ?Encoding
    {
        return array_find(
            [Encoding::UTF_16LE, Encoding::UTF_16BE, Encoding::UTF_8],
            fn (Encoding $encoding) => str_starts_with($bytes, $encoding->byteOrderMark()),
        );
    }

    /**
     * UTF-16 without a mark shows as zeros in one byte of most pairs and hardly ever in the other.
     */
    private static function fromZeros(string $sample): ?Encoding
    {
        $zeros = [0, 0];

        for ($at = strpos($sample, "\0"); $at !== false; $at = strpos($sample, "\0", $at + 1)) {
            $zeros[$at % 2]++;
        }

        $even = $zeros[0] * 100 / intdiv(strlen($sample) + 1, 2);
        $odd = $zeros[1] * 100 / intdiv(strlen($sample), 2);

        return match (true) {
            $even < 2 && $odd > 60 => Encoding::UTF_16LE,
            $even > 60 && $odd < 2 => Encoding::UTF_16BE,
            default => null,
        };
    }

    /**
     * The encoding an XML declaration names. UTF-16 is passed over: a declaration that can be read
     * byte by byte is not in it.
     */
    private static function fromXmlDeclaration(string $start): ?Encoding
    {
        if (! preg_match('/\A\s*<\?xml\s[^?>]*?\bencoding\s*=\s*(["\'])([^"\'?>]+)\1/', $start, $found)) {
            return null;
        }

        $encoding = Encoding::named($found[2]);

        return $encoding?->isUtf16() ? null : $encoding;
    }

    private static function isAscii(string $bytes): bool
    {
        return mb_check_encoding($bytes, 'ASCII');
    }

    /**
     * Whether the bytes are UTF-8 with at least one sequence of several bytes. The old forms of five
     * and six bytes pass, and a sequence cut off by the end of the file is not looked at.
     */
    private static function isUtf8(string $bytes): bool
    {
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return ! self::isAscii($bytes);
        }

        $cutOff = '/(?:[\xC0-\xFD]|[\xE0-\xFD][\x80-\xBF]|[\xF0-\xFD][\x80-\xBF]{2}|[\xF8-\xFD][\x80-\xBF]{3}|[\xFC\xFD][\x80-\xBF]{4})\z/';

        if (preg_match($cutOff, substr($bytes, -6), $found)) {
            $bytes = substr($bytes, 0, -strlen($found[0]));
        }

        return ! self::isAscii($bytes) && self::isSequences($bytes);
    }

    /**
     * Whether the bytes are nothing but whole sequences. They are taken in pieces, because one
     * match over a large file runs into the limits of the expression engine.
     */
    private static function isSequences(string $bytes): bool
    {
        $sequences = '/\A(?:[\x00-\x7F]|[\xC0-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF7][\x80-\xBF]{3}|[\xF8-\xFB][\x80-\xBF]{4}|[\xFC\xFD][\x80-\xBF]{5})++/';

        for ($at = 0; $at < strlen($bytes); $at += strlen($found[0])) {
            if (preg_match($sequences, substr($bytes, $at, 65_536), $found) !== 1) {
                return false;
            }
        }

        return true;
    }
}
