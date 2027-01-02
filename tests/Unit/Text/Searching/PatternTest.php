<?php

use App\Text\Searching\Pattern;
use App\Text\Searching\Query;
use App\Text\Searching\SearchFailed;

it('finds the first match from a place on', function (Query $query, string $text, int $from, ?array $match) {
    expect(new Pattern($query)->first($text, $from))->toBe($match);
})->with([
    'text as it is' => [new Query('a.b'), 'axb a.b', 0, [4, 7]],
    'any case' => [new Query('ÉT'), 'un été', 0, [3, 6]],
    'its own case' => [new Query('Foo', matchesCase: true), 'foo Foo', 0, [4, 7]],
    'from a place' => [new Query('a'), 'a b a', 1, [4, 5]],
    'at the place' => [new Query('a'), 'a b a', 4, [4, 5]],
    'none further on' => [new Query('a'), 'a b', 1, null],
    'a whole word' => [new Query('foo', wholeWords: true), 'foobar barfoo foo_1 foo', 0, [20, 23]],
    'a word between symbols' => [new Query('foo', wholeWords: true), '(foo)', 0, [1, 4]],
    'symbols as whole words' => [new Query('->', wholeWords: true), 'a->b', 0, [1, 3]],
    'a word with an accent beside it' => [new Query('t', wholeWords: true), 'été t', 0, [6, 7]],
    'an expression' => [new Query('\d+', isExpression: true), 'a 12', 0, [2, 4]],
    'a choice of whole words' => [new Query('a|bc', isExpression: true, wholeWords: true), 'ab bcd bc', 0, [7, 9]],
    'no empty match' => [new Query('x*', isExpression: true), 'aéxx', 0, [3, 5]],
    'nothing but empty matches' => [new Query('^$', isExpression: true), '', 0, null],
    'the start of a line, not of the search' => [new Query('^a', isExpression: true), 'aa', 1, null],
]);

it('finds the last match that ends before a place', function (string $text, int $until, ?array $match) {
    expect(new Pattern(new Query('aa'))->last($text, $until))->toBe($match);
})->with([['aa aa aa', PHP_INT_MAX, [6, 8]], ['aa aa aa', 7, [3, 5]], ['aa aa aa', 5, [3, 5]], ['aa aa aa', 1, null], ['b', 1, null]]);

it('replaces every match, with what the groups stand for only in an expression', function () {
    expect(new Pattern(new Query('a', '$1\t'))->replaceIn('bAa'))->toBe('b$1\t$1\t')
        ->and(new Pattern(new Query('(\w)(\d)?', '[$2${1}\1|$0|\t|\\\\|\$1]', isExpression: true))->replaceIn('a1 b'))->toBe("[1aa|a1|\t|\\|\$1] [bb|b|\t|\\|\$1]")
        ->and(new Pattern(new Query('x*', '-', isExpression: true))->replaceIn('axxb'))->toBe('a-b')
        ->and(new Pattern(new Query('a', ''))->replaceIn('banana'))->toBe('bnn')
        ->and(new Pattern(new Query('a'))->countIn('banana'))->toBe(3)
        ->and(new Pattern(new Query('x*', isExpression: true))->countIn('axxb x'))->toBe(2);
});

it('replaces a stretch only when that is a match', function () {
    $pattern = new Pattern(new Query('(b)a', '$1!', isExpression: true));

    expect($pattern->replacementOf('baba', 2, 4))->toBe('b!')
        ->and($pattern->replacementOf('baba', 1, 4))->toBeNull()
        ->and($pattern->replacementOf('baba', 0, 4))->toBeNull()
        ->and($pattern->replacementOf('xx', 0, 2))->toBeNull();
});

it('says why something cannot be searched for or put in', function (Query $query, string $why) {
    expect(fn () => new Pattern($query))->toThrow(SearchFailed::class, $why);
})->with([
    [new Query(''), 'There is nothing to search for.'],
    [new Query('(a', isExpression: true), 'This is no regular expression: missing closing parenthesis.'],
    [new Query('a', "b\nc"), 'What is put in cannot hold a line break.'],
    [new Query('a', 'b\n', isExpression: true), 'What is put in cannot hold a line break.'],
]);

it('takes a backslash before n for what it is', function () {
    expect(new Pattern(new Query('a', 'C:\new'))->replaceIn('a'))->toBe('C:\new')
        ->and(new Pattern(new Query('a', 'C:\\\\new', isExpression: true))->replaceIn('a'))->toBe('C:\new');
});

it('stops at an expression that would go on for ever, and does not say that nothing was found', function () {
    $pattern = new Pattern(new Query('(a+)+$', isExpression: true));
    $line = str_repeat('a', 50_000).'b';

    expect(fn () => $pattern->first($line))->toThrow(SearchFailed::class, 'takes too long')
        ->and(fn () => $pattern->countIn($line))->toThrow(SearchFailed::class)
        ->and(fn () => $pattern->replaceIn($line))->toThrow(SearchFailed::class);
});
