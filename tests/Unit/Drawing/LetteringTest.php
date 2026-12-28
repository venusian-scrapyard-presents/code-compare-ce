<?php

use App\Drawing\Lettering;
use Tests\Fixtures\FixedLine;

// Every character is 10 points wide.
beforeEach(function () {
    $this->lettering = FixedLine::lettering();
});

it('leaves a text that fits as it is', function () {
    expect($this->lettering->cut('name.php', 80.0))->toBe('name.php')
        ->and($this->lettering->fits('name.php', 80.0))->toBeTrue()
        ->and($this->lettering->fits('name.php', 79.0))->toBeFalse();
});

it('cuts a text at its end, as late as the room allows', function (string $text, float $room, string $cut) {
    expect($this->lettering->cut($text, $room))->toBe($cut)
        ->and($this->lettering->width($cut))->toBeLessThanOrEqual($room);
})->with([
    ['name.php', 79.0, 'name.p…'],
    ['name.php', 45.0, 'nam…'],
    ['name.php', 20.0, 'n…'],
    ['ünïcödé', 50.0, 'ünïc…'],
]);

it('shows nothing where not even one character fits', function () {
    expect($this->lettering->cut('name', 15.0))->toBe('')
        ->and($this->lettering->cut('name', 0.0))->toBe('')
        ->and($this->lettering->line(''))->toBeNull();
});

it('keeps a line it has set', function () {
    $set = 0;
    $lettering = new Lettering(function (string $text) use (&$set) {
        $set++;

        return new FixedLine($text);
    }, keep: 2);

    expect($lettering->line('12'))->toBe($lettering->line('12'))
        ->and($set)->toBe(1);

    // Past what it keeps, it starts over.
    $lettering->line('a');
    $lettering->line('b');
    $lettering->line('12');
    expect($set)->toBe(4);
});

it('sets a name that is no text, or has a line break, as something that can be read', function () {
    expect($this->lettering->line("a\xFFb")->words)->toBe('a?b')
        ->and($this->lettering->line("a\nb")->words)->toBe('a␣b')
        ->and($this->lettering->cut("\xFF\xFFabcdef", 40.0))->toBe('??a…');
});

it('goes without text that cannot be set', function () {
    $lettering = new Lettering(fn () => null);

    expect($lettering->width('name'))->toBe(0.0)
        ->and($lettering->line('name'))->toBeNull();
});
