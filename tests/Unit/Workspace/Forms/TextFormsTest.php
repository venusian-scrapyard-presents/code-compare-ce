<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Searching\Query;
use App\Text\Settings;
use App\Text\Side;
use App\Workspace\Forms\FindForm;
use App\Workspace\Forms\GoToForm;
use App\Workspace\Forms\RulesForm;

it('can search once there is something that can be searched for', function () {
    $form = new FindForm(new Query(replacement: "a\nb"));
    expect($form->canStart())->toBeFalse()->and($form->problem())->toBeNull();

    $form->query = $form->query->with(text: '(', isExpression: true);
    expect($form->canStart())->toBeFalse()->and($form->problem())->toStartWith('This is no regular expression');

    $form->query = $form->query->with(text: '()');
    expect($form->canStart())->toBeTrue()
        ->and(new FindForm($form->query, isReplacing: true)->problem())->toBe('What is put in cannot hold a line break.');
});

it('reads a line, and a column after it', function (string $typed, ?array $place, ?string $problem) {
    $form = new GoToForm(['LEFT' => 1_200, 'RIGHT' => 1], Side::LEFT, $typed);

    expect($form->place())->toBe($place)
        ->and($form->problem())->toBe($problem)
        ->and($form->canStart())->toBe(! is_null($place) && is_null($problem));
})->with([
    ['', null, null],
    ['  ', null, null],
    ['120', [120, 1], null],
    [' 120 : 8 ', [120, 8], null],
    ['120:0', [120, 1], null],
    ['1200', [1_200, 1], null],
    ['1201', [1_201, 1], 'The left side has lines 1 to 1,200.'],
    ['0', [0, 1], 'The left side has lines 1 to 1,200.'],
    ['x', null, 'Type the number of a line, such as 120, or of a line and a column, such as 120:8.'],
]);

it('goes by the lines of the side that is chosen', function () {
    $form = new GoToForm(['LEFT' => 5, 'RIGHT' => 1], Side::LEFT, '3');
    $form->side = Side::RIGHT;

    expect($form->problem())->toBe('The right side has one line.');
});

it('changes the rules, and offers only what counts for the way lines are aligned', function () {
    $form = new RulesForm(new Settings(ignoreUnimportant: true));
    $form->weigh(leadingWhitespace: true);
    $form->weigh(caseSensitive: false);
    $form->change(compareLineEndings: true);
    $form->skew = '3,000';

    expect($form->rules()->importance)->toMatchObject(['leadingWhitespace' => true, 'caseSensitive' => false, 'trailingWhitespace' => false])
        ->and($form->rules())->toMatchObject(['compareLineEndings' => true, 'skewTolerance' => 3_000, 'ignoreUnimportant' => true])
        ->and([$form->looksAhead(), $form->canPairByCloseness()])->toBe([true, true]);

    $form->change(neverAlignDifferences: true);
    expect($form->canPairByCloseness())->toBeFalse();

    $form->change(alignment: AlignmentMode::MYERS, neverAlignDifferences: false);
    expect([$form->looksAhead(), $form->canPairByCloseness()])->toBe([false, false]);

    $form->reset();
    expect($form->rules())->toEqual(new Settings(ignoreUnimportant: true));
});

it('refuses a number of lines that is none, but only where it counts', function (string $typed) {
    $form = new RulesForm(new Settings);
    $form->skew = $typed;
    expect($form->problem())->toBe('The number of lines to look ahead is from 1 to 30,000.')->and($form->canStart())->toBeFalse();

    $form->change(alignment: AlignmentMode::UNALIGNED);
    expect($form->canStart())->toBeTrue()->and($form->rules()->skewTolerance)->toBe(2_000);
})->with(['', '0', '30001', 'x', '-5', '99999999999999999999']);
