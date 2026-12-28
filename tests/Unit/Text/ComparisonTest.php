<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Alignment\Block;
use App\Text\Comparison;
use App\Text\ComparisonResult;
use App\Text\Document;
use App\Text\LineResult;
use App\Text\Row;
use App\Text\RowRange;
use App\Text\RowState;
use App\Text\Settings;
use App\Text\Side;
use Tests\Fixtures\Alignments;

function comparisonOf(string $left, string $right, Settings $settings = new Settings): Comparison
{
    return Comparison::of(Document::fromBytes($left), Document::fromBytes($right), $settings);
}

/**
 * A comparison whose rows have the given results, each row a pair of lines.
 */
function comparisonWith(LineResult ...$results): Comparison
{
    $comparison = new Comparison(Document::fromBytes(''), Document::fromBytes(''));
    $comparison->replace(0, 0, array_map(fn (LineResult $result, int $line) => new Row($line, $line, $result), $results, array_keys($results)));

    return $comparison;
}

it('holds the rows of two documents, each with its lines, its result and its state', function () {
    $comparison = comparisonOf("a();\nold();\n\nb();\n", "a();\nnew();\n\tb();\n");

    expect(array_map(fn (Row $row) => [$row->left, $row->right, $row->result, $row->state()], $comparison->rows()))->toBe([
        [0, 0, LineResult::SAME, RowState::UNCHANGED],
        [1, 1, LineResult::IMPORTANT, RowState::CHANGED_IMPORTANT],
        [2, null, LineResult::UNIMPORTANT, RowState::LEFT_ORPHAN_UNIMPORTANT],
        [3, 2, LineResult::UNIMPORTANT, RowState::CHANGED_UNIMPORTANT],
        [4, 3, LineResult::SAME, RowState::UNCHANGED],
    ])->and($comparison)->toHaveCount(5)
        ->and($comparison->isComplete())->toBeTrue()
        ->and($comparison->row(2)->has(Side::LEFT))->toBeTrue()
        ->and($comparison->row(2)->has(Side::RIGHT))->toBeFalse();
});

it('aligns in the mode its settings name', function (AlignmentMode $mode, array $rows) {
    $comparison = comparisonOf("\$a=1;\n\$count=0;\n\$b=2;", "\$a=1;\n\$log=true;\n\$count=1;\n\$b=2;", new Settings(alignment: $mode));

    expect(array_map(fn (Row $row) => [$row->left, $row->right], $comparison->rows()))->toBe($rows);
})->with([
    [AlignmentMode::STANDARD, [[0, 0], [null, 1], [1, 2], [2, 3]]],
    [AlignmentMode::PATIENCE, [[0, 0], [null, 1], [1, 2], [2, 3]]],
    [AlignmentMode::MYERS, [[0, 0], [1, 1], [null, 2], [2, 3]]],
    [AlignmentMode::UNALIGNED, [[0, 0], [1, 1], [2, 2], [null, 3]]],
]);

it('judges an orphan by the settings', function () {
    $always = comparisonOf("a();\n\nb();", "a();\nb();", new Settings(orphansAlwaysImportant: true));

    expect($always->row(1)->state())->toBe(RowState::LEFT_ORPHAN_IMPORTANT)
        ->and(comparisonOf("a();\n\nb();", "a();\nb();")->row(1)->state())->toBe(RowState::LEFT_ORPHAN_UNIMPORTANT);
});

it('takes a missing newline at the end of one file as no difference', function () {
    $comparison = comparisonOf("a();\n", 'a();');

    expect(array_map(fn (Row $row) => [$row->left, $row->right, $row->state()], $comparison->rows()))->toBe([
        [0, 0, RowState::UNCHANGED],
        [1, null, RowState::UNCHANGED],
    ])->and($comparison->result())->toBe(ComparisonResult::SAME);
});

it('compares a file with an empty file', function () {
    $comparison = comparisonOf("a();\nb();\n", '');

    expect(array_map(fn (Row $row) => [$row->left, $row->right, $row->state()], $comparison->rows()))->toBe([
        [0, null, RowState::LEFT_ORPHAN_IMPORTANT],
        [1, null, RowState::LEFT_ORPHAN_IMPORTANT],
        [2, 0, RowState::UNCHANGED],
    ])->and(comparisonOf('', '')->result())->toBe(ComparisonResult::SAME);
});

it('gives one result for the pair', function (string $left, string $right, ComparisonResult $result) {
    expect(comparisonOf($left, $right)->result())->toBe($result);
})->with([
    'the same' => ["a();\nb();\n", "a();\nb();\n", ComparisonResult::SAME],
    'another indentation' => ["a();\n  b();\n", "a();\n\tb();\n", ComparisonResult::UNIMPORTANT_DIFFERENCES],
    'a blank line more' => ["a();\n\nb();\n", "a();\nb();\n", ComparisonResult::UNIMPORTANT_DIFFERENCES],
    'a changed line' => ["a();\n  b();\n", "a();\n\tc();\n", ComparisonResult::IMPORTANT_DIFFERENCES],
    'a line more' => ["a();\n", "a();\nb();\n", ComparisonResult::IMPORTANT_DIFFERENCES],
    'line endings, which are not compared unless asked' => ["a();\r\nb();\r\n", "a();\nb();\n", ComparisonResult::SAME],
]);

it('compares line endings when asked', function () {
    expect(comparisonOf("a();\r\nb();", "a();\nb();", new Settings(compareLineEndings: true))->result())
        ->toBe(ComparisonResult::IMPORTANT_DIFFERENCES);
});

it('counts difference sections with unimportant differences and without', function (array $results, int $with, int $without) {
    $comparison = comparisonWith(...$results);

    expect($comparison->sections())->toBe($with)
        ->and($comparison->sections(ignoringUnimportant: true))->toBe($without);
})->with([
    'no rows' => [[], 0, 0],
    'all the same' => [[LineResult::SAME, LineResult::SAME], 0, 0],
    'one run of differences' => [[LineResult::SAME, LineResult::IMPORTANT, LineResult::UNIMPORTANT, LineResult::IMPORTANT, LineResult::SAME], 1, 2],
    'a same row ends a section' => [[LineResult::IMPORTANT, LineResult::SAME, LineResult::IMPORTANT], 2, 2],
    'unimportant sections are not counted when ignored' => [[LineResult::UNIMPORTANT, LineResult::SAME, LineResult::IMPORTANT, LineResult::SAME, LineResult::UNIMPORTANT], 3, 1],
    'a section at each end' => [[LineResult::IMPORTANT, LineResult::IMPORTANT, LineResult::SAME, LineResult::SAME, LineResult::IMPORTANT], 2, 2],
    'a replaced row counts as unimportant' => [[LineResult::REPLACED, LineResult::SAME, LineResult::REPLACED, LineResult::IMPORTANT], 2, 1],
    'a row not compared yet is no difference' => [[LineResult::UNKNOWN, LineResult::IMPORTANT, LineResult::UNKNOWN], 1, 1],
]);

it('counts the sections of two documents', function () {
    $comparison = comparisonOf("one();\n\ntwo();\nthree();\nfour();\n", "uno();\ntwo();\n\tthree();\nfour();\nfive();\n");

    expect($comparison->sections())->toBe(3)
        ->and($comparison->sections(ignoringUnimportant: true))->toBe(2)
        ->and($comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES);
});

it('gives the strongest result among a stretch of rows', function () {
    $comparison = comparisonWith(LineResult::SAME, LineResult::UNIMPORTANT, LineResult::SAME, LineResult::IMPORTANT, LineResult::REPLACED, LineResult::SAME);

    expect($comparison->strongest(0, 1))->toBe(LineResult::SAME)
        ->and($comparison->strongest(0, 3))->toBe(LineResult::UNIMPORTANT)
        ->and($comparison->strongest(1, 3))->toBe(LineResult::IMPORTANT)
        ->and($comparison->strongest(4, 2))->toBe(LineResult::UNIMPORTANT)
        ->and($comparison->strongest(5, 1))->toBe(LineResult::SAME)
        ->and($comparison->strongest(5, 50))->toBe(LineResult::SAME)
        ->and($comparison->strongest(2, 0))->toBe(LineResult::SAME)
        ->and($comparison->strongest())->toBe(LineResult::IMPORTANT);
});

it('gives the strongest result among the rows that have a line on one side', function () {
    $comparison = comparisonWith();
    $comparison->replace(0, 0, [
        new Row(0, 0, LineResult::SAME),
        new Row(1, null, LineResult::IMPORTANT),
        new Row(null, 1, LineResult::UNIMPORTANT),
        new Row(2, 2, LineResult::SAME),
    ]);

    expect($comparison->strongest(side: Side::LEFT))->toBe(LineResult::IMPORTANT)
        ->and($comparison->strongest(side: Side::RIGHT))->toBe(LineResult::UNIMPORTANT)
        ->and($comparison->strongest(0, 2, Side::RIGHT))->toBe(LineResult::SAME);
});

it('keeps what was found when unimportant differences are ignored, so the switch needs no new comparison', function () {
    $ignoring = new Settings(ignoreUnimportant: true);
    $comparison = comparisonOf("a();\n  b();\n", "a();\n\tb();\n", $ignoring);

    expect($comparison->row(1)->result)->toBe(LineResult::UNIMPORTANT)
        ->and($comparison->row(1)->result->under($ignoring))->toBe(LineResult::SAME)
        ->and(array_map(fn (Row $row) => [$row->left, $row->right], $comparison->rows()))
        ->toBe(array_map(fn (Row $row) => [$row->left, $row->right], comparisonOf("a();\n  b();\n", "a();\n\tb();\n")->rows()));
});

it('hands rows over as they are aligned', function () {
    $shared = implode("\n", Alignments::lines('shared', 300));
    $comparison = new Comparison(
        Document::fromBytes($shared."\nold();\n".implode("\n", Alignments::lines('left', 250))),
        Document::fromBytes($shared."\nnew();\n".implode("\n", Alignments::lines('right', 250))),
        new Settings(skewTolerance: 100),
    );
    $building = $comparison->build();

    expect($comparison)->toHaveCount(0)
        ->and($building->current())->toBe(300)
        ->and($comparison)->toHaveCount(300)
        ->and($comparison->isComplete())->toBeFalse()
        ->and($comparison->row(299)->result)->toBe(LineResult::SAME);

    $counts = [...$building];

    expect($counts)->toBe(array_values(array_unique($counts)))
        ->and($comparison->isComplete())->toBeTrue()
        ->and($comparison)->toHaveCount(551);
});

it('gives a stretch of rows and puts other rows in the place of one', function () {
    $comparison = comparisonOf("a();\nold();\nb();", "a();\nnew();\nb();");
    $places = fn (array $rows) => array_map(fn (Row $row) => [$row->left, $row->right], $rows);

    expect($places($comparison->rows(1, 2)))->toBe([[1, 1], [2, 2]])
        ->and($comparison->sections())->toBe(1);

    $comparison->replace(1, 1, [new Row(1, null, LineResult::IMPORTANT), new Row(null, 1, LineResult::IMPORTANT)]);

    expect($places($comparison->rows()))->toBe([[0, 0], [1, null], [null, 1], [2, 2]])
        ->and($comparison->row(2)->state())->toBe(RowState::RIGHT_ORPHAN_IMPORTANT)
        ->and($comparison->sections())->toBe(1);

    $comparison->replace(1, 2, []);

    expect($places($comparison->rows()))->toBe([[0, 0], [2, 2]])
        ->and($comparison->result())->toBe(ComparisonResult::SAME);
});

it('finds the row of a line and the first line at or below a row', function () {
    $comparison = comparisonWith();
    $comparison->replace(0, 0, [new Row(null, 0), new Row(null, 1), new Row(0, 2), new Row(1, null), new Row(2, null), new Row(null, 3)]);

    expect(array_map(fn (int $line) => $comparison->rowOf(Side::LEFT, $line), [0, 1, 2]))->toBe([2, 3, 4])
        ->and(array_map(fn (int $line) => $comparison->rowOf(Side::RIGHT, $line), [0, 1, 2, 3]))->toBe([0, 1, 2, 5])
        ->and(fn () => $comparison->rowOf(Side::LEFT, 3))->toThrow(OutOfRangeException::class)
        ->and(fn () => $comparison->rowOf(Side::LEFT, -1))->toThrow(OutOfRangeException::class);

    $comparison = comparisonOf("a();\nb();", "a();\nx();\ny();\nb();");

    expect(array_map(fn (Row $row) => [$row->left, $row->right], $comparison->rows()))->toBe([[0, 0], [null, 1], [null, 2], [1, 3]])
        ->and(array_map(fn (int $row) => $comparison->lineFrom(Side::LEFT, $row), [0, 1, 2, 3, 4]))->toBe([0, 1, 1, 1, 2]);
});

it('finds the row of every line, whatever the gaps', function () {
    $random = Alignments::seeded(7);

    for ($round = 0; $round < 40; $round++) {
        $left = Alignments::randomLines($random, 40, 60);
        $comparison = comparisonOf(implode("\n", $left), implode("\n", Alignments::edited($random, $left, 25)));

        foreach (Side::cases() as $side) {
            foreach (array_keys($comparison->document($side)->lines()) as $line) {
                expect($comparison->row($comparison->rowOf($side, $line))->line($side))->toBe($line);
            }
        }
    }
});

it('gives the section a row stands in', function () {
    $comparison = comparisonWith(LineResult::UNIMPORTANT, LineResult::IMPORTANT, LineResult::IMPORTANT, LineResult::SAME, LineResult::IMPORTANT);

    expect($comparison->sectionAt(2))->toEqual(new RowRange(0, 3))
        ->and($comparison->sectionAt(2, ignoringUnimportant: true))->toEqual(new RowRange(1, 2))
        ->and($comparison->sectionAt(0, ignoringUnimportant: true))->toBeNull()
        ->and($comparison->sectionAt(3))->toBeNull()
        ->and($comparison->sectionAt(4))->toEqual(new RowRange(4, 1))
        ->and($comparison->sectionAt(4)->rows())->toBe([4])
        ->and($comparison->sectionAt(2)->rows())->toBe([0, 1, 2]);
});

it('numbers the rows below an edit again', function () {
    $comparison = comparisonOf("a();\nb();\nc();", "a();\nc();");
    $comparison->shift(1, 2, -1);

    expect(array_map(fn (Row $row) => [$row->left, $row->right, $row->result], $comparison->rows()))->toBe([
        [0, 0, LineResult::SAME],
        [3, null, LineResult::IMPORTANT],
        [4, 0, LineResult::SAME],
    ]);
});

it('takes blocks that were found elsewhere', function () {
    $left = Document::fromBytes("a();\nb();");
    $right = Document::fromBytes("b();");
    $comparison = Comparison::fromBlocks($left, $right, new Settings, [Block::leftOnly(0, 0, 1), Block::paired(1, 0, 1)]);

    expect($comparison->isComplete())->toBeTrue()
        ->and(array_map(fn (Row $row) => [$row->left, $row->right, $row->result], $comparison->rows()))->toBe([
            [0, null, LineResult::IMPORTANT],
            [1, 0, LineResult::SAME],
        ]);
});

it('refuses rows that are not there', function () {
    $comparison = comparisonOf('a();', 'a();');

    expect(fn () => $comparison->row(1))->toThrow(OutOfRangeException::class)
        ->and(fn () => $comparison->row(-1))->toThrow(OutOfRangeException::class)
        ->and(fn () => $comparison->replace(1, 1, []))->toThrow(OutOfRangeException::class)
        ->and(fn () => new Row(null, null))->toThrow(InvalidArgumentException::class);
});

it('holds every line of both documents once, whatever the mode', function (AlignmentMode $mode) {
    $random = Alignments::seeded(41);

    for ($round = 0; $round < 30; $round++) {
        $left = Alignments::randomLines($random, 60, 8);
        $right = Alignments::edited($random, $left, 6);
        $comparison = comparisonOf(implode("\n", $left), implode("\r\n", $right), new Settings(alignment: $mode));

        $lines = fn (Side $side) => array_values(array_filter(
            array_map(fn (Row $row) => $side === Side::LEFT ? $row->left : $row->right, $comparison->rows()),
            fn (?int $line) => ! is_null($line),
        ));

        expect($lines(Side::LEFT))->toBe(array_keys($comparison->left->lines()))
            ->and($lines(Side::RIGHT))->toBe(array_keys($comparison->right->lines()))
            ->and($comparison->strongest())->not->toBe(LineResult::UNKNOWN);
    }
})->with(AlignmentMode::cases());
