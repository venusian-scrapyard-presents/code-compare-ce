<?php

use App\Text\Comparison;
use App\Text\Document;
use App\Text\Editing\Draft;
use App\Text\Line;
use App\Text\LineEnding;
use App\Text\LineResult;
use App\Text\Row;
use App\Text\Side;

function pairToEdit(string $left, string $right): Comparison
{
    return Comparison::of(Document::fromBytes($left), Document::fromBytes($right));
}

/**
 * @return list<array{int|null, int|null, LineResult}>
 */
function rowsOf(Comparison $comparison): array
{
    return array_map(fn (Row $row) => [$row->left, $row->right, $row->result], $comparison->rows());
}

it('changes the rows it was given, compares them and numbers the rows below again', function () {
    $comparison = pairToEdit("a();\nb();\nc();", "a();\nb();\nc();");
    $draft = new Draft($comparison, 1, 1);
    $draft->put(1, Side::RIGHT, null);
    $draft->add(2, Side::RIGHT, [new Line('x();'), new Line('y();')]);
    $change = $draft->change();
    $before = rowsOf($comparison);
    $change->apply($comparison);

    expect($comparison->right->toBytes())->toBe("a();\nx();\ny();\nc();")
        ->and($comparison->left->toBytes())->toBe("a();\nb();\nc();")
        ->and(rowsOf($comparison))->toBe([
            [0, 0, LineResult::SAME],
            [1, null, LineResult::IMPORTANT],
            [null, 1, LineResult::IMPORTANT],
            [null, 2, LineResult::IMPORTANT],
            [2, 3, LineResult::SAME],
        ]);

    $change->revert($comparison);

    expect($comparison->right->toBytes())->toBe("a();\nb();\nc();")
        ->and(rowsOf($comparison))->toBe($before);
});

it('is no change when it puts back what was there', function () {
    $comparison = pairToEdit("a();\nb();", "a();\nc();");
    $draft = new Draft($comparison, 0, 2);
    $draft->put(1, Side::LEFT, $comparison->left->line(1));

    expect($draft->change())->toBeNull();
});

it('keeps only the rows between the first and the last that differ', function () {
    $comparison = pairToEdit("a();\nb();\nc();\nd();", "a();\nb();\nc();\nd();");
    $draft = new Draft($comparison, 0, 4);
    $draft->put(2, Side::LEFT, new Line('x();', LineEnding::UNIX));
    $change = $draft->change();

    expect($change->row)->toBe(2)
        ->and($change->rowsBefore)->toHaveCount(1)
        ->and($change->rowsAfter)->toHaveCount(1)
        ->and($change->left->first)->toBe(2)
        ->and($change->touches(Side::LEFT))->toBeTrue()
        ->and($change->touches(Side::RIGHT))->toBeFalse();
});

it('takes the ending off the line that becomes the last, however far above it is', function () {
    $comparison = pairToEdit("a();\nb();", "a();\nx();\ny();\nb();");

    expect(rowsOf($comparison)[3])->toBe([1, 3, LineResult::SAME]);

    $draft = new Draft($comparison, 3, 1);
    $draft->put(3, Side::LEFT, null);
    $change = $draft->change();
    $change->apply($comparison);

    expect($comparison->left->toBytes())->toBe('a();')
        ->and($change->row)->toBe(0)
        ->and($comparison)->toHaveCount(4);

    $change->revert($comparison);

    expect($comparison->left->toBytes())->toBe("a();\nb();");
});

it('gives the old last line an ending when a line comes after it', function () {
    $comparison = pairToEdit("a();\r\nb();", "a();\nb();\nc();");
    $draft = new Draft($comparison, 2, 1);
    $draft->put(2, Side::LEFT, new Line('c();', LineEnding::UNIX));
    $draft->change()->apply($comparison);

    expect($comparison->left->toBytes())->toBe("a();\r\nb();\r\nc();")
        ->and(rowsOf($comparison)[2])->toBe([2, 2, LineResult::SAME]);
});

it('leaves one empty line when a side loses every line', function () {
    $comparison = pairToEdit("a();\nb();", 'x();');
    $row = $comparison->rowOf(Side::RIGHT, 0);
    $draft = new Draft($comparison, $row, 1);
    $draft->put($row, Side::RIGHT, null);
    $draft->change()->apply($comparison);

    expect($comparison->right->toBytes())->toBe('')
        ->and($comparison->right)->toHaveCount(1)
        ->and($comparison->rowOf(Side::RIGHT, 0))->toBe($row);
});
