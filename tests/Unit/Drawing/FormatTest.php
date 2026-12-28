<?php

use App\Drawing\Format;
use App\Folders\Tally;

beforeEach(function () {
    $this->format = new Format('en_US', new DateTimeZone('UTC'));
});

it('writes a size in bytes with separators, and nothing for none', function () {
    expect($this->format->size(1234567))->toBe('1,234,567')
        ->and($this->format->size(0))->toBe('0')
        ->and($this->format->size(null))->toBe('');
});

it('separates thousands in the plain locale too', function () {
    expect(new Format('en_US_POSIX')->size(1234567))->toBe('1,234,567');
});

it('writes a time with the date and the seconds, in its zone', function () {
    expect($this->format->time(1700000000))->toBe('Nov 14, 2023 at 10:13:20 PM')
        ->and($this->format->time(1700000000.9))->toBe('Nov 14, 2023 at 10:13:20 PM')
        ->and(new Format('en_US', new DateTimeZone('Asia/Tokyo'))->time(1700000000))->toBe('Nov 15, 2023 at 7:13:20 AM')
        ->and(new Format('en_US_POSIX', new DateTimeZone('UTC'))->time(1700000000))->toBe('Nov 14, 2023 at 10:13:20 PM')
        ->and($this->format->time(null))->toBe('');
});

it('writes a time of today without the date, until midnight', function () {
    // 1700000000 is 22:13:20 in UTC, and already the next day in Tokyo.
    $now = 1700000000;
    $clock = function () use (&$now): int {
        return $now;
    };
    $here = new Format('en_US', new DateTimeZone('UTC'), $clock);

    expect($here->time(1700000000))->toBe('Today, 10:13:20 PM')
        ->and($here->time(1699920000))->toBe('Today, 12:00:00 AM')
        ->and($here->time(1699919999))->toBe('Nov 13, 2023 at 11:59:59 PM')
        ->and($here->time(1700006400))->toBe('Nov 15, 2023 at 12:00:00 AM')
        ->and(new Format('en_US', new DateTimeZone('Asia/Tokyo'), $clock)->time(1699970400))->toBe('Nov 14, 2023 at 11:00:00 PM');

    $now = 1700006400;
    expect($here->time(1700000000))->toBe('Nov 14, 2023 at 10:13:20 PM')
        ->and($here->time(1700006401))->toBe('Today, 12:00:01 AM');
});

it('writes an amount in the unit that suits it, to two decimals', function (int $bytes, string $text) {
    expect($this->format->amount($bytes))->toBe($text);
})->with([
    [0, '0.00 KB'],
    [512, '0.50 KB'],
    [5601, '5.47 KB'],
    [1048575, '1.00 MB'],
    [7874806, '7.51 MB'],
    [3221225472, '3.00 GB'],
    [2199023255552, '2,048.00 GB'],
]);

it('knows a zone on every computer', function () {
    expect(DateTimeZone::listIdentifiers())->toContain(Format::systemZone()->getName());
});

it('says what is selected, or what there is', function () {
    expect($this->format->tally(new Tally(6, 0, 5601), false))->toBe('6 file(s), 5.47 KB')
        ->and($this->format->tally(new Tally(6, 0, 5601), true))->toBe('6 file(s) selected, 5.47 KB')
        ->and($this->format->tally(new Tally(5593, 2, 7874806), true))->toBe('5593 file(s) selected, 7.51 MB');
});

it('writes a time in the order and with the clock it is given', function () {
    $british = new Format('en_GB', new DateTimeZone('UTC'), fn () => 1700000000, "d MMM y 'at' HH:mm:ss", 'HH:mm:ss');

    expect($british->time(1600000000))->toBe('13 Sept 2020 at 12:26:40')
        ->and($british->time(1700000000))->toBe('Today, 22:13:20');
});
