<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Settings;
use Tests\Fixtures\Alignments;

beforeEach(function () {
    $this->myers = new Settings(alignment: AlignmentMode::MYERS);
});

it('pairs the stretches both files keep and makes orphans of removed and added lines', function () {
    expect(Alignments::texts(['a();', 'b();', 'c();', 'd();'], ['a();', 'c();', 'd();', 'e();'], $this->myers))->toBe([
        ['a();', 'a();'], ['b();', null], ['c();', 'c();'], ['d();', 'd();'], [null, 'e();'],
    ]);
});

it('pairs a replaced stretch by position and leaves the rest as orphans', function () {
    expect(Alignments::texts(['a();', 'x();', 'y();', 'z();', 'b();'], ['a();', 'p();', 'q();', 'b();'], $this->myers))->toBe([
        ['a();', 'a();'], ['x();', 'p();'], ['y();', 'q();'], ['z();', null], ['b();', 'b();'],
    ])->and(Alignments::texts(['a();', 'x();', 'b();'], ['a();', 'p();', 'q();', 'b();'], $this->myers))->toBe([
        ['a();', 'a();'], ['x();', 'p();'], [null, 'q();'], ['b();', 'b();'],
    ]);
});

it('gives a replaced stretch as a deleted block and an added block when differences are never aligned', function () {
    $blocks = Alignments::blocks(
        ['a();', 'x();', 'y();', 'z();', 'b();'],
        ['a();', 'p();', 'q();', 'b();'],
        $this->myers->with(neverAlignDifferences: true),
    );

    expect(Alignments::shape($blocks))->toBe(['paired 1', 'left_only 3', 'right_only 2', 'paired 1']);
});

it('pairs changed lines by position, not by how alike they are', function () {
    expect(Alignments::texts(['$a=1;', '$count=0;', '$b=2;'], ['$a=1;', '$log=true;', '$count=1;', '$b=2;'], $this->myers))->toBe([
        ['$a=1;', '$a=1;'], ['$count=0;', '$log=true;'], [null, '$count=1;'], ['$b=2;', '$b=2;'],
    ]);
});

it('gives the same rows whatever the skew tolerance and closeness are', function () {
    $random = Alignments::seeded(23);

    for ($round = 0; $round < 40; $round++) {
        $left = Alignments::randomLines($random);
        $right = Alignments::edited($random, $left);

        expect(Alignments::rows($left, $right, $this->myers->with(skewTolerance: 1, closenessMatching: false)))
            ->toBe(Alignments::rows($left, $right, $this->myers));
    }
});

it('matches lines by their key text', function () {
    expect(Alignments::rows(['a();', "\tb();", 'c();'], ['b();', 'c();'], $this->myers))->toBe([[0, null], [1, 0], [2, 1]]);
});

it('does not walk from the top first, so a blank line may be paired with a changed line', function () {
    expect(Alignments::texts(['a();', '', 'x();', 'b();'], ['a();', 'y();', 'b();'], $this->myers))->toBe([
        ['a();', 'a();'], ['', 'y();'], ['x();', null], ['b();', 'b();'],
    ]);
});

it('finds a match however far apart the two places are', function () {
    $shared = Alignments::lines('shared', 5);
    $left = [...Alignments::lines('inserted', 3_000), ...$shared];
    $rows = Alignments::texts($left, $shared, $this->myers->with(skewTolerance: 50));

    expect(count(array_filter($rows, fn (array $row) => $row[0] === $row[1])))->toBe(5);
});

it('aligns an empty side', function () {
    expect(Alignments::blocks([], [], $this->myers))->toBe([])
        ->and(Alignments::shape(Alignments::blocks(['a();', 'b();'], [], $this->myers)))->toBe(['left_only 2'])
        ->and(Alignments::shape(Alignments::blocks([], ['a();'], $this->myers)))->toBe(['right_only 1']);
});
