<?php

use App\Text\Alignment\Lines;
use App\Text\ReadFailed;
use App\Text\Alignment\AlignmentMode;
use App\Text\Alignment\PatienceFallback;
use App\Text\Settings;
use Tests\Fixtures\Alignments;

beforeEach(function () {
    $this->patience = new Settings(alignment: AlignmentMode::PATIENCE);
});

it('anchors on the lines that occur once on each side, as many as keep their order', function () {
    expect(Alignments::texts(['a();', 'b();', 'c();', 'd();'], ['b();', 'c();', 'd();', 'a();'], $this->patience))->toBe([
        ['a();', null], ['b();', 'b();'], ['c();', 'c();'], ['d();', 'd();'], [null, 'a();'],
    ]);
});

it('pairs the matching lines at the start and at the end of a region first', function () {
    $left = ['same();', '}', 'x();', '}', 'tail();'];
    $right = ['same();', '}', 'y();', 'z();', '}', 'tail();'];

    expect(Alignments::texts($left, $right, $this->patience->with(neverAlignDifferences: true)))->toBe([
        ['same();', 'same();'], ['}', '}'], ['x();', null], [null, 'y();'], [null, 'z();'], ['}', '}'], ['tail();', 'tail();'],
    ]);
});

it('shows a function put in between two others as one added block', function () {
    $left = ['function a() {', 'one();', '}', '', 'function c() {', 'three();', '}'];
    $right = ['function a() {', 'one();', '}', '', 'function b() {', 'two();', '}', '', 'function c() {', 'three();', '}'];

    expect(Alignments::differences($left, $right, $this->patience))->toBe([
        [null, 'function b() {'], [null, 'two();'], [null, '}'], [null, ''],
    ]);
});

it('judges uniqueness again inside each smaller region', function () {
    $left = ['first();', 'twice();', 'p();', 'middle();', 'twice();', 'q();'];
    $right = ['first();', 'r();', 'twice();', 'middle();', 's();', 'twice();'];

    expect(Alignments::texts($left, $right, $this->patience))->toBe([
        ['first();', 'first();'],
        [null, 'r();'],
        ['twice();', 'twice();'],
        ['p();', null],
        ['middle();', 'middle();'],
        [null, 's();'],
        ['twice();', 'twice();'],
        ['q();', null],
    ]);
});

it('chooses how to align a region without such a line by the settings, the repeats and the size', function (Settings $settings, int $repeated, int $longer, PatienceFallback $fallback) {
    expect(PatienceFallback::for($settings, $repeated, $longer))->toBe($fallback);
})->with([
    'small and not repetitive' => [new Settings, 0, 10, PatienceFallback::GAP_FILLER],
    'a thousand repeated lines, five thousand lines' => [new Settings, 1_000, 5_000, PatienceFallback::GAP_FILLER],
    'one repeated line more' => [new Settings, 1_001, 5_000, PatienceFallback::WINDOWS],
    'one line more' => [new Settings, 1_000, 5_001, PatienceFallback::WINDOWS],
    'closeness off' => [new Settings(closenessMatching: false), 0, 10, PatienceFallback::BY_POSITION],
    'closeness off, however large' => [new Settings(closenessMatching: false), 9_000, 9_000, PatienceFallback::BY_POSITION],
    'never align' => [new Settings(neverAlignDifferences: true), 0, 10, PatienceFallback::BLOCKS],
    'never align, with closeness off as well' => [new Settings(closenessMatching: false, neverAlignDifferences: true), 0, 10, PatienceFallback::BLOCKS],
]);

it('aligns a region without such a line by closeness', function () {
    expect(Alignments::texts(['$a=1;', '$count=0;', '$b=2;'], ['$a=1;', '$log=true;', '$count=1;', '$b=2;'], $this->patience))->toBe([
        ['$a=1;', '$a=1;'], [null, '$log=true;'], ['$count=0;', '$count=1;'], ['$b=2;', '$b=2;'],
    ]);
});

it('pairs such a region by position when closeness is off', function () {
    $blocks = Alignments::blocks(['x1();', 'x2();'], ['y1();', 'y2();', 'y3();'], $this->patience->with(closenessMatching: false));

    expect(Alignments::shape($blocks))->toBe(['paired 2', 'right_only 1'])
        ->and(Alignments::shape(Alignments::blocks(['x1();', 'x2();', 'x3();'], ['y1();'], $this->patience->with(closenessMatching: false))))
        ->toBe(['paired 1', 'left_only 2']);
});

it('gives such a region as one deleted block and one added block when differences are never aligned', function () {
    $blocks = Alignments::blocks(['x1();', 'x2();'], ['y1();', 'y2();', 'y3();'], $this->patience->with(neverAlignDifferences: true));

    expect(Alignments::shape($blocks))->toBe(['left_only 2', 'right_only 3']);
});

it('aligns a region with more than a thousand repeated lines on the left by windows', function (int $repeats, array $shape) {
    $left = ['a();', ...array_fill(0, $repeats, 'again();'), 'again();'];
    $right = ['b();', 'c();', 'again();'];

    expect(Alignments::shape(Alignments::blocks($left, $right, $this->patience->with(skewTolerance: 2))))->toBe($shape);
})->with([
    'a thousand: in one piece' => [1_000, ['paired 2', 'left_only 999', 'paired 1']],
    'a thousand and one: window by window, so the lines left over come in blocks of 200' => [
        1_001, ['paired 2', 'left_only 200', 'left_only 200', 'left_only 200', 'left_only 200', 'left_only 200', 'paired 1'],
    ],
]);

it('walks from the top before it looks for anchors', function () {
    expect(Alignments::rows(['a();', '', 'b();', 'c();'], ['a();', 'b();', '', 'c();'], $this->patience))->toBe([
        [0, 0], [1, null], [2, 1], [null, 2], [3, 3],
    ]);
});

it('aligns an empty side', function () {
    expect(Alignments::blocks([], [], $this->patience))->toBe([])
        ->and(Alignments::shape(Alignments::blocks(['a();', 'b();'], [], $this->patience)))->toBe(['left_only 2'])
        ->and(Alignments::shape(Alignments::blocks([], ['a();'], $this->patience)))->toBe(['right_only 1']);
});

it('stops with a reason when its lists would not fit in memory', function () {
    $limit = ini_set('memory_limit', '1G');

    try {
        Lines::requireRoom(1_000);
        expect(fn () => Lines::requireRoom(1_000_000_000))->toThrow(ReadFailed::class, 'more lines than there is memory');
    } finally {
        ini_set('memory_limit', $limit);
    }
});
