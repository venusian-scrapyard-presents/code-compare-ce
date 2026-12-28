<?php

namespace App\Drawing;

use App\Folders\Tally;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use Locale;
use NumberFormatter;

/**
 * Sizes, times and counts as the user reads them, in the system's time zone. The words are English, as the
 * app's are; the order of a date and its clock are those the system gives, when it gives them.
 */
class Format
{
    private readonly DateTimeZone $zone;

    private readonly IntlDateFormatter $dates;

    /** For a time of today. */
    private readonly IntlDateFormatter $times;

    private readonly NumberFormatter $numbers;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /** @var array{int, int} The first second of today, and of tomorrow. */
    private array $today = [0, 0];

    /**
     * @param  (Closure(): int)|null  $clock  The Unix time now, or null for the computer's.
     * @param  string|null  $date  The Unicode pattern for a date with its time, or null for the app's own.
     * @param  string|null  $time  The same for a time alone.
     */
    public function __construct(?string $locale = null, ?DateTimeZone $zone = null, ?Closure $clock = null, ?string $date = null, ?string $time = null)
    {
        $locale ??= Locale::getDefault();
        $this->zone = $zone ?? self::systemZone();
        $this->clock = $clock ?? time(...);
        $pattern = fn (string $pattern) => new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $this->zone, null, $pattern);
        $this->dates = $pattern($date ?? "MMM d, y 'at' h:mm:ss a");
        $this->times = $pattern("'Today,' ".($time ?? 'h:mm:ss a'));
        $this->numbers = new NumberFormatter($locale, NumberFormatter::DECIMAL);
        $this->numbers->setAttribute(NumberFormatter::GROUPING_USED, 1);

        // The plain locale a program starts with when none is set has separators and no use for them.
        if ($this->numbers->getAttribute(NumberFormatter::GROUPING_SIZE) < 1) {
            $this->numbers->setAttribute(NumberFormatter::GROUPING_SIZE, 3);
        }
    }

    /**
     * The zone the computer is set to. PHP has one of its own, which a Mac's settings do not change.
     */
    public static function systemZone(): DateTimeZone
    {
        $file = is_link('/etc/localtime') ? (string) readlink('/etc/localtime') : '';
        $name = str_contains($file, 'zoneinfo/') ? explode('zoneinfo/', $file, 2)[1] : '';

        return new DateTimeZone(in_array($name, DateTimeZone::listIdentifiers(), true) ? $name : date_default_timezone_get());
    }

    /**
     * A size in bytes, so that a small difference can be seen. Empty when it is not known.
     */
    public function size(?int $bytes): string
    {
        return is_null($bytes) ? '' : $this->numbers->format($bytes);
    }

    /**
     * A Unix time, without the date when it is today. Empty when there is none.
     */
    public function time(int|float|null $time): string
    {
        if (is_null($time)) {
            return '';
        }

        [$midnight, $tomorrow] = $this->today();
        $time = (int) floor($time);

        return ($time >= $midnight && $time < $tomorrow ? $this->times : $this->dates)->format($time);
    }

    /**
     * What many files come to, in the largest unit of which there is one, from kilobytes on.
     */
    public function amount(int $bytes): string
    {
        $amount = $bytes / 1024;
        $unit = 'KB';

        foreach (['MB', 'GB'] as $larger) {
            if (round($amount, 2) < 1024) {
                break;
            }

            [$amount, $unit] = [$amount / 1024, $larger];
        }

        return number_format($amount, 2)." {$unit}";
    }

    public function files(int $count): string
    {
        return "{$count} file(s)";
    }

    public function folders(int $count): string
    {
        return "{$count} folder(s)";
    }

    /**
     * What a status bar says of the files on one side.
     */
    public function tally(Tally $tally, bool $isSelection): string
    {
        return $this->files($tally->files).($isSelection ? ' selected' : '').', '.$this->amount($tally->bytes);
    }

    /**
     * @return array{int, int}
     */
    private function today(): array
    {
        $now = ($this->clock)();

        if ($now < $this->today[0] || $now >= $this->today[1]) {
            $midnight = new DateTimeImmutable("@{$now}")->setTimezone($this->zone)->setTime(0, 0);
            $this->today = [$midnight->getTimestamp(), $midnight->modify('+1 day')->getTimestamp()];
        }

        return $this->today;
    }
}
