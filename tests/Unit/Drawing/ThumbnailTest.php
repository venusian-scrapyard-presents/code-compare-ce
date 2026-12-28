<?php

use App\Drawing\Palette;
use App\Drawing\ThumbnailLayout;
use App\Drawing\ThumbnailPainter;
use App\Drawing\ThumbnailScene;
use Surface\Drawing\CommandDump;
use Tests\Fixtures\EditedPairs;

it('gives each row a point while they fit', function () {
    $layout = new ThumbnailLayout(114.0, 40);

    expect($layout->points())->toBe(40)
        ->and($layout->rowsOf(12))->toBe([12, 13])
        ->and($layout->y(12))->toBe(19.0)
        ->and($layout->rowAt(19.5))->toBe(12)
        ->and($layout->rowAt(0.0))->toBe(0)
        ->and($layout->rowAt(110.0))->toBe(39);
});

it('has every row in one point when they do not fit, and the last row in the last', function (int $rows) {
    $layout = new ThumbnailLayout(114.0, $rows);
    $next = 0;

    for ($point = 0; $point < $layout->points(); $point++) {
        [$from, $to] = $layout->rowsOf($point);
        expect($from)->toBe($next)->and($to)->toBeGreaterThan($from)
            ->and($layout->y($from))->toBe(7.0 + $point)
            ->and($layout->y($to - 1))->toBe(7.0 + $point)
            ->and($layout->rowAt(7.0 + $point))->toBe($from);
        $next = $to;
    }

    expect($layout->points())->toBe(100)->and($next)->toBe($rows);
})->with([101, 137, 1000, 20_011]);

it('scrolls instead when that is allowed', function () {
    $layout = new ThumbnailLayout(114.0, 250, scrolls: true, top: 120);

    expect($layout->last())->toBe(150)
        ->and($layout->points())->toBe(100)
        ->and($layout->rowsOf(5))->toBe([125, 126])
        ->and($layout->y(130))->toBe(17.0)
        ->and($layout->rowAt(17.0))->toBe(130)
        ->and(new ThumbnailLayout(114.0, 250)->last())->toBe(0);
});

it('has the strongest colour of the rows of a point, on the sides that have a line', function () {
    $rows = array_fill(0, 200, 'a|a');
    $rows[10] = 'b  b|b b';
    $rows[11] = 'c|d';
    $rows[20] = 'e  e|e e';
    $rows[21] = 'e  e|e e';
    $rows[22] = 'e  e|e e';
    $rows[40] = 'only|~';
    $comparison = EditedPairs::aligned($rows)->comparison;
    $layout = new ThumbnailLayout(114.0, 200);
    [$left, $right] = ThumbnailScene::marksOf($layout, $comparison, false);

    expect($left)->toBe([
        [5, 1, 'thumbnail-important'],
        [10, 2, 'thumbnail-unimportant'],
        [20, 1, 'thumbnail-important-orphan'],
    ])->and($right)->toBe([
        [5, 1, 'thumbnail-important'],
        [10, 2, 'thumbnail-unimportant'],
    ]);

    expect(ThumbnailScene::marksOf($layout, $comparison, true)[1])->toBe([[5, 1, 'thumbnail-important']])
        ->and(ThumbnailScene::marksOf(new ThumbnailLayout(5.0, 0), $comparison, false))->toBe([[], []]);
});

it('looks only at the rows that show while it is scrolled', function () {
    $rows = array_fill(0, 200, 'a|a');
    $rows[150] = 'b|c';
    $comparison = EditedPairs::aligned($rows)->comparison;

    expect(ThumbnailScene::marksOf(new ThumbnailLayout(64.0, 200, scrolls: true, top: 140), $comparison, false)[0])
        ->toBe([[10, 1, 'thumbnail-important']]);
});

it('draws the marks, the outline of what is on screen and the current row, once', function () {
    $painter = new ThumbnailPainter(new Palette(require dirname(__DIR__, 3).'/config/colors.php'));
    $scene = fn (int $current) => new ThumbnailScene(new ThumbnailLayout(114.0, 100), [[[3, 2, 'thumbnail-important']], []], [10, 29], $current);
    $drawing = $painter->draw($scene(12));
    $drawing->commands->play($dump = new CommandDump);

    // The left column begins 10 points across. The outline is two points wider than the columns.
    expect((string) $dump)->toMatch('/^\s*fill path.*FFFF4141/m')
        ->toContain('fill-rect 8 16 18 1')
        ->toContain('fill-rect 8 37 18 1')
        ->and($painter->draw($scene(12)))->toBeNull()
        ->and($painter->draw($scene(13)))->not->toBeNull()
        ->and($painter->draw($scene(13), whole: true))->not->toBeNull();
});
