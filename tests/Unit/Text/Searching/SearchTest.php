<?php

use App\Text\Comparison;
use App\Text\Searching\Hit;
use App\Text\Searching\Pattern;
use App\Text\Searching\Query;
use App\Text\Searching\Search;
use App\Text\Searching\SearchedSides;
use App\Text\Side;
use App\Text\Viewing\VisibleRows;
use Tests\Fixtures\EditedPairs;

/** Runs a search to its end, and says how often it paused. */
function ranToItsEnd(Generator $work): array
{
    $pauses = 0;

    for (; $work->valid(); $work->next()) {
        $pauses++;
    }

    return [$work->getReturn(), $pauses];
}

beforeEach(function () {
    $this->over = function (array $rows, SearchedSides $sides = SearchedSides::BOTH, ?callable $shown = null, int $part = 1_048_576): Search {
        $comparison = EditedPairs::aligned($rows)->comparison;

        return new Search($comparison, is_null($shown) ? VisibleRows::all(count($comparison)) : $shown($comparison), new Pattern(new Query('x')), $sides->sides(), $part);
    };
    $this->next = function (Search $search, Side $side, int $row, int $offset, int $direction = 1, bool $wraps = true): ?string {
        $hit = ranToItsEnd($search->next($side, $row, $offset, $direction, $wraps))[0];

        return is_null($hit) ? null : "{$hit->side->name} {$hit->line}:{$hit->start}-{$hit->end}".($hit->hasWrapped ? ' wrapped' : '');
    };
});

it('goes down one side, then the other, and round', function () {
    $search = ($this->over)(['x|a', 'a|axx', 'ax|a']);

    expect(($this->next)($search, Side::LEFT, 0, 0))->toBe('LEFT 0:0-1')
        ->and(($this->next)($search, Side::LEFT, 0, 1))->toBe('LEFT 2:1-2')
        ->and(($this->next)($search, Side::LEFT, 2, 2))->toBe('RIGHT 1:1-2')
        ->and(($this->next)($search, Side::RIGHT, 1, 2))->toBe('RIGHT 1:2-3')
        ->and(($this->next)($search, Side::RIGHT, 1, 3))->toBe('LEFT 0:0-1 wrapped')
        ->and(($this->next)($search, Side::RIGHT, 1, 3, wraps: false))->toBeNull();
});

it('goes up the same way back', function () {
    $search = ($this->over)(['x|a', 'a|axx', 'ax|a']);

    expect(($this->next)($search, Side::RIGHT, 2, 1, -1))->toBe('RIGHT 1:2-3')
        ->and(($this->next)($search, Side::RIGHT, 1, 2, -1))->toBe('RIGHT 1:1-2')
        ->and(($this->next)($search, Side::RIGHT, 1, 1, -1))->toBe('LEFT 2:1-2')
        ->and(($this->next)($search, Side::LEFT, 2, 1, -1))->toBe('LEFT 0:0-1')
        ->and(($this->next)($search, Side::LEFT, 0, 0, -1))->toBe('RIGHT 1:2-3 wrapped')
        ->and(($this->next)($search, Side::LEFT, 0, 0, -1, wraps: false))->toBeNull();
});

it('comes back to the only match there is', function () {
    $search = ($this->over)(['a|a', 'bx|a', 'a|a']);

    expect(($this->next)($search, Side::LEFT, 1, 2))->toBe('LEFT 1:1-2 wrapped')
        ->and(($this->next)($search, Side::LEFT, 1, 1, -1))->toBe('LEFT 1:1-2 wrapped');
});

it('searches one side only when told to, from the height of the caret', function () {
    $search = ($this->over)(['x|x', 'x|a', '~|a', 'x|x'], SearchedSides::RIGHT);

    expect(($this->next)($search, Side::LEFT, 1, 1))->toBe('RIGHT 3:0-1')
        ->and(($this->next)($search, Side::LEFT, 1, 1, -1))->toBe('RIGHT 0:0-1');
});

it('begins on a gap with the line below it, or going up with the one above', function () {
    $search = ($this->over)(['x|a', '~|a', 'x|a'], SearchedSides::LEFT);

    expect(($this->next)($search, Side::LEFT, 1, 0))->toBe('LEFT 1:0-1')
        ->and(($this->next)($search, Side::LEFT, 1, 0, -1))->toBe('LEFT 0:0-1');
});

it('passes over lines a filter hides', function () {
    $search = ($this->over)(['x|x', 'x|b', 'x|x', 'x|c'], SearchedSides::LEFT, fn (Comparison $of) => VisibleRows::of($of, differences: true, same: false));

    expect(($this->next)($search, Side::LEFT, 1, 1))->toBe('LEFT 3:0-1')
        ->and(($this->next)($search, Side::LEFT, 3, 0, -1))->toBe('LEFT 1:0-1')
        ->and(ranToItsEnd($search->all())[0])->toBe([['LEFT' => [1, 3]], 2]);
});

it('lists the lines with a match on both sides, and counts the matches', function () {
    expect(ranToItsEnd(($this->over)(['xx|a', 'a|x', '~|ax'])->all())[0])->toBe([['LEFT' => [0], 'RIGHT' => [1, 2]], 4]);
});

it('pauses on the way, and finds the same', function () {
    $rows = array_map(fn (int $row) => $row % 700 === 5 ? 'x|a' : 'a|a', range(0, 2_999));
    [$whole, $none] = ranToItsEnd(($this->over)($rows)->all());
    [$found, $pauses] = ranToItsEnd(($this->over)($rows, part: 10_000)->all());

    expect($none)->toBe(0)->and($pauses)->toBeGreaterThan(20)->and($found)->toBe($whole);

    foreach ([1, -1] as $direction) {
        [$hit, $pauses] = ranToItsEnd(($this->over)($rows, part: 1_000)->next(Side::LEFT, 1_500, 0, $direction, true));
        expect($hit)->toEqual(new Hit(Side::LEFT, $direction > 0 ? 2_105 : 1_405, 0, 1))->and($pauses)->toBeGreaterThan(3);
    }
});

it('finds what going over every line would, from any place', function (int $seed) {
    mt_srand($seed);
    $words = ['x', 'a', 'axbx', '~', 'xx', ''];
    $rows = array_map(function () use ($words): string {
        $left = $words[mt_rand(0, 5)];

        return $left.'|'.($left === '~' ? 'x' : $words[mt_rand(0, 5)]);
    }, range(1, 12));
    $rows = ['a|a', ...$rows];
    $comparison = EditedPairs::aligned($rows)->comparison;
    $all = [];

    foreach (Side::cases() as $side) {
        foreach ($comparison->document($side)->lines() as $number => $line) {
            foreach (str_split($line->text) as $at => $letter) {
                $letter === 'x' && $all[] = [$side, $number, $at];
            }
        }
    }

    $row = mt_rand(0, 12);
    $side = Side::cases()[mt_rand(0, 1)];
    $line = $comparison->lineFrom($side, $row);
    $place = [$side === Side::LEFT ? 0 : 1, $line, 0];
    $key = fn (array $one) => [$one[0] === Side::LEFT ? 0 : 1, $one[1], $one[2]];
    $below = array_find($all, fn (array $one) => $key($one) >= $place) ?? $all[0] ?? null;
    $above = array_find(array_reverse($all), fn (array $one) => $key($one) < $place) ?? array_last($all);

    foreach ([[1, $below], [-1, $above]] as [$direction, $expected]) {
        $hit = ranToItsEnd(($this->over)($rows)->next($side, $row, 0, $direction, true))[0];
        expect(is_null($hit) ? null : [$hit->side, $hit->line, $hit->start])->toBe($expected);
    }
})->with(range(1, 30));
