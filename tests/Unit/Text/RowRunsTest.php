<?php

use App\Text\LineResult;
use App\Text\Row;
use App\Text\RowRuns;
use App\Text\Side;

/**
 * @return list<Row>
 */
function rowsOfRuns(RowRuns $runs): array
{
    return array_map($runs->row(...), count($runs) > 0 ? range(0, count($runs) - 1) : []);
}

/**
 * Rows whose lines rise on both sides, as a comparison has them.
 *
 * @return list<Row>
 */
function risingRows(int $count, int $left = 0, int $right = 0): array
{
    $rows = [];

    while (count($rows) < $count) {
        $kind = mt_rand(0, 5);
        $result = [LineResult::SAME, LineResult::SAME, LineResult::IMPORTANT, LineResult::UNIMPORTANT][mt_rand(0, 3)];
        $rows[] = new Row($kind === 0 ? null : $left++, $kind === 1 ? null : $right++, $result);
    }

    return $rows;
}

it('holds what a plain list of the rows would, after any edits', function (int $seed) {
    mt_srand($seed);
    $list = risingRows(80);
    $runs = new RowRuns;
    array_map(fn (Row $row) => $runs->add($row->left, $row->right, $row->result), $list);

    for ($edit = 0; $edit < 60; $edit++) {
        $from = mt_rand(0, count($list));
        $count = min(count($list) - $from, mt_rand(0, 5));
        $before = array_slice($list, 0, $from);
        $lines = fn (string $side) => count(array_filter($before, fn (Row $row) => ! is_null($row->{$side})));
        $put = risingRows(mt_rand(0, 5), $lines('left'), $lines('right'));
        $grown = fn (string $side) => count(array_filter($put, fn (Row $row) => ! is_null($row->{$side})))
            - count(array_filter(array_slice($list, $from, $count), fn (Row $row) => ! is_null($row->{$side})));
        [$left, $right] = [$grown('left'), $grown('right')];

        array_splice($list, $from, $count, $put);
        $list = array_map(fn (Row $row, int $place) => $place < $from + count($put) ? $row : new Row(
            is_null($row->left) ? null : $row->left + $left,
            is_null($row->right) ? null : $row->right + $right,
            $row->result,
        ), $list, array_keys($list));
        $runs->splice($from, $count, $put);
        $runs->shift($from + count($put), $left, $right);
    }

    expect(rowsOfRuns($runs))->toEqual($list)
        ->and(rowsOfRuns(unserialize(serialize($runs))))->toEqual($list)
        ->and($runs->row(count($list)))->toBeNull();

    foreach ($list as $place => $row) {
        is_null($row->left) || expect($runs->rowOf(Side::LEFT, $row->left))->toBe($place);
        is_null($row->right) || expect($runs->rowOf(Side::RIGHT, $row->right))->toBe($place);
    }

    foreach ([[0, null], [7, 20], [30, 1_000]] as [$from, $count]) {
        $seen = [];

        foreach ($runs->runs($from, $count) as [$at, $length, $left, $right, $result]) {
            for ($place = 0; $place < $length; $place++) {
                $seen[$at + $place] = new Row(is_null($left) ? null : $left + $place, is_null($right) ? null : $right + $place, $result);
            }
        }

        expect($seen)->toEqual(array_slice($list, $from, $count, preserve_keys: true));
    }

    $upwards = 0;

    foreach ($runs->runsAbove(40) as [$at, $length, , , $result]) {
        expect($list[$at]->result)->toBe($result);
        $upwards += $length;
    }

    expect($upwards)->toBe(41);
})->with(range(1, 25));

it('makes one run of rows that go on from each other, and joins them again after an undo', function () {
    $runs = new RowRuns;
    $runs->add(0, 0, LineResult::SAME, 1_000_000);
    $runs->splice(500, 1, [new Row(500, 500, LineResult::IMPORTANT)]);
    expect(iterator_to_array($runs->runs(), false))->toHaveCount(3);

    $runs->splice(500, 1, [new Row(500, 500, LineResult::SAME)]);
    expect(iterator_to_array($runs->runs(), false))->toBe([[0, 1_000_000, 0, 0, LineResult::SAME]]);
});

it('finds no row for a line that is not there', function () {
    $runs = new RowRuns;
    $runs->add(0, null, LineResult::IMPORTANT, 3);

    expect($runs->rowOf(Side::RIGHT, 0))->toBeNull()
        ->and($runs->rowOf(Side::LEFT, 3))->toBeNull()
        ->and($runs->rowOf(Side::LEFT, 2))->toBe(2);
});
