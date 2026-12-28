<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Settings;
use Tests\Fixtures\Alignments;

beforeEach(function () {
    $this->unaligned = new Settings(alignment: AlignmentMode::UNALIGNED);
});

it('pairs lines by position', function () {
    expect(Alignments::rows(['a();', 'b();', 'c();'], ['x();', 'y();'], $this->unaligned))->toBe([[0, 0], [1, 1], [2, null]])
        ->and(Alignments::rows(['x();'], ['a();', 'b();'], $this->unaligned))->toBe([[0, 0], [null, 1]]);
});

it('does not look for a line that matches further on', function () {
    expect(Alignments::texts(['x();', 'a();', 'b();'], ['a();', 'b();', 'y();'], $this->unaligned))->toBe([
        ['x();', 'a();'], ['a();', 'b();'], ['b();', 'y();'],
    ]);
});

it('steps over unimportant lines with no counterpart until the first important lines that do not match', function () {
    expect(Alignments::texts(['a();', '', 'b();', 'x();', 'c();'], ['a();', 'b();', 'y();', 'd();'], $this->unaligned))->toBe([
        ['a();', 'a();'], ['', null], ['b();', 'b();'], ['x();', 'y();'], ['c();', 'd();'],
    ]);
});

it('pairs by position from where the walk ended, waiting lines included', function () {
    expect(Alignments::texts(['a();', '', 'x();', 'c();'], ['a();', 'y();', 'c();', 'd();'], $this->unaligned))->toBe([
        ['a();', 'a();'], ['', 'y();'], ['x();', 'c();'], ['c();', 'd();'],
    ]);
});

it('uses no closeness and looks no further than one line whatever the settings say', function () {
    $left = ['$count=0;', '$b=2;'];
    $right = ['$log=true;', '$count=1;', '$b=2;'];
    $rows = [[0, 0], [1, 1], [null, 2]];

    expect(Alignments::rows($left, $right, $this->unaligned))->toBe($rows)
        ->and(Alignments::rows($left, $right, $this->unaligned->with(skewTolerance: 5_000, closenessMatching: true)))->toBe($rows);
});

it('gives the lines one side has more as orphans in blocks of up to 200', function () {
    $blocks = Alignments::blocks(['x();'], ['y();', ...Alignments::lines('more', 449)], $this->unaligned);

    expect(Alignments::shape($blocks))->toBe(['paired 1', 'right_only 200', 'right_only 200', 'right_only 49']);
});

it('puts lines that do not match on rows of their own when differences are never aligned', function () {
    expect(Alignments::texts(['x();', 'a();'], ['y();', 'a();'], $this->unaligned->with(neverAlignDifferences: true)))->toBe([
        ['x();', null], [null, 'y();'], ['a();', 'a();'],
    ]);
});
