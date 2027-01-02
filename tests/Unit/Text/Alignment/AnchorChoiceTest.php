<?php

use App\Text\Alignment\AnchorChoice;
use App\Text\Alignment\Input;
use App\Text\Alignment\Run;
use App\Text\Alignment\Tuning;
use Tests\Fixtures\Alignments;

/**
 * A run over files of important lines, each of weight 70.
 */
function runAt(int $left, int $right, int $length): Run
{
    return new Run($left, $right, $length, 70 * $length);
}

/**
 * @return array{int, int, int, int}|null
 */
function besideChosen(Run $chosen, Run $run): ?array
{
    $weights = Input::ofTexts(Alignments::lines('line', 100), [])->reachEnd()->left;
    $left = AnchorChoice::beside($chosen, $run, $weights, new Tuning);

    return is_null($left) ? null : [$left->left, $left->right, $left->length, $left->score];
}

it('scores a run by the weights of its left lines', function () {
    $input = Input::ofTexts(['a();', '', '  ', 'b();'], ['a();', '', '  ', 'b();', 'c();'])->reachEnd();

    expect(Run::of(0, 0, 4, $input->left)->score)->toBe(70 + 2 + 31 + 70)
        ->and(Run::of(1, 1, 2, $input->left)->score)->toBe(33);
});

it('keeps a weaker run that lies wholly before or wholly after the chosen one', function () {
    expect(besideChosen(runAt(20, 20, 10), runAt(0, 5, 10)))->toBe([0, 5, 10, 700])
        ->and(besideChosen(runAt(20, 20, 10), runAt(10, 10, 10)))->toBe([10, 10, 10, 700])
        ->and(besideChosen(runAt(20, 20, 10), runAt(30, 30, 10)))->toBe([30, 30, 10, 700])
        ->and(besideChosen(runAt(20, 20, 10), runAt(45, 31, 9)))->toBe([45, 31, 9, 630]);
});

it('trims a weaker run that reaches into the chosen one with its tail, and scores it again', function () {
    expect(besideChosen(runAt(20, 20, 10), runAt(5, 8, 14)))->toBe([5, 8, 12, 840])
        ->and(besideChosen(runAt(20, 30, 10), runAt(8, 5, 14)))->toBe([8, 5, 12, 840]);
});

it('trims a weaker run that reaches into the chosen one with its head', function () {
    expect(besideChosen(runAt(0, 0, 10), runAt(5, 8, 20)))->toBe([10, 13, 15, 1_050])
        ->and(besideChosen(runAt(0, 0, 10), runAt(8, 5, 20)))->toBe([13, 10, 15, 1_050]);
});

it('drops a trimmed run that no longer scores more than 500', function () {
    expect(besideChosen(runAt(20, 20, 10), runAt(11, 14, 10)))->toBeNull()
        ->and(besideChosen(runAt(20, 20, 10), runAt(10, 12, 16)))->toBe([10, 12, 8, 560])
        ->and(besideChosen(runAt(20, 20, 10), runAt(10, 13, 16)))->toBeNull();
});

it('discards a weaker run that crosses the chosen one or lies inside it', function () {
    expect(besideChosen(runAt(10, 0, 5), runAt(0, 10, 5)))->toBeNull()
        ->and(besideChosen(runAt(10, 10, 5), runAt(0, 5, 30)))->toBeNull()
        ->and(besideChosen(runAt(0, 0, 30), runAt(5, 10, 10)))->toBeNull()
        ->and(besideChosen(runAt(0, 10, 30), runAt(12, 0, 9)))->toBeNull();
});

it('takes the highest score first, then the earlier start on the right, then on the left', function () {
    expect(runAt(8, 0, 9)->outranks(runAt(0, 8, 8)))->toBeTrue()
        ->and(runAt(0, 8, 8)->outranks(runAt(8, 0, 9)))->toBeFalse()
        ->and(runAt(8, 0, 8)->outranks(runAt(0, 8, 8)))->toBeTrue()
        ->and(runAt(0, 8, 8)->outranks(runAt(8, 0, 8)))->toBeFalse()
        ->and(runAt(0, 4, 8)->outranks(runAt(8, 4, 8)))->toBeTrue()
        ->and(runAt(8, 4, 8)->outranks(runAt(0, 4, 8)))->toBeFalse();
});

it('chooses anchors that keep their order on both sides, and gives them in file order', function () {
    $weights = Input::ofTexts(Alignments::lines('line', 100), [])->reachEnd()->left;
    $places = fn (array $runs) => array_map(fn (Run $run) => [$run->left, $run->right, $run->length], $runs);

    $chosen = AnchorChoice::choose([
        runAt(40, 40, 20),
        runAt(60, 10, 12),
        runAt(0, 0, 10),
        runAt(30, 25, 18),
        runAt(70, 80, 9),
    ], $weights, new Tuning);

    expect($places($chosen))->toBe([[0, 0, 10], [30, 25, 10], [40, 40, 20], [70, 80, 9]])
        ->and($places(AnchorChoice::choose([runAt(0, 8, 8), runAt(8, 0, 8)], $weights, new Tuning)))->toBe([[8, 0, 8]])
        ->and(AnchorChoice::choose([], $weights, new Tuning))->toBe([]);
});
