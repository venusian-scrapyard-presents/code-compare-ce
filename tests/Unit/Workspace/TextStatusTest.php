<?php

use App\Sessions\Session;
use App\Text\Side;
use App\Workspace\TextComparison;
use App\Workspace\TextFileInfo;
use App\Workspace\TextStatus;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;

beforeEach(function () {
    $this->open = function (array $rows): TextComparison {
        $text = new TextComparison(Session::text('/a', '/b'));
        $text->load(EditedPairs::aligned($rows));

        return $text;
    };
});

it('says how many sections differ', function (array $rows, string $result) {
    expect(TextStatus::of(($this->open)($rows))->result)->toBe($result);
})->with([
    [['a|a'], '0 difference section(s)'],
    [['a|b'], '1 difference section(s)'],
    [['a|b', 'c|c', '~|d', 'e|e', 'f  f|f f'], '3 difference section(s)'],
]);

it('says how the row of the caret differs', function (Side $side, int $row, string $state) {
    $text = ($this->open)(['a|a', '~|new', 'x|y', 'a  a|a a', 'left|~', ' |~', '~| ']);
    $text->selection->place($side, $row);

    expect(TextStatus::of($text)->row)->toBe($state);
})->with([
    [Side::LEFT, 0, 'Same'],
    [Side::LEFT, 1, 'Right Orphan, Important'],
    [Side::RIGHT, 1, 'Right Orphan, Important'],
    [Side::LEFT, 2, 'Important Difference'],
    [Side::LEFT, 3, 'Unimportant Difference'],
    [Side::RIGHT, 4, 'Left Orphan, Important'],
    [Side::LEFT, 5, 'Left Orphan, Unimportant'],
    [Side::LEFT, 6, 'Right Orphan, Unimportant'],
]);

it('says under each side which line and column the caret is at, and what is there', function () {
    $text = ($this->open)(["\tab|\tab", '~|new', 'x|y']);
    $text->selection->place(Side::LEFT, 0, 2);
    expect(TextStatus::of($text)->placeOn(Side::LEFT))->toBe('1: 10  Default text');

    $text->selection->place(Side::RIGHT, 1, 3);
    expect(TextStatus::of($text)->placeOn(Side::RIGHT))->toBe('2: 4  Default text')
        ->and(TextStatus::of($text)->placeOn(Side::LEFT))->toBe('');

    $text->selection->place(Side::RIGHT, 2);
    expect(TextStatus::of($text)->placeOn(Side::RIGHT))->toBe('3: 1  Default text')
        ->and(TextStatus::of($text)->placeOn(Side::LEFT))->toBe('2: 1  Default text');
});

it('says how typing goes in, or that the side can only be read, and how long loading took', function () {
    $text = ($this->open)(['a|b']);
    $text->finish(0.1234);
    expect(TextStatus::of($text)->mode)->toBe('Insert')
        ->and(TextStatus::of($text)->time)->toBe('Load time: 0.12 seconds');

    $text->editing->allowEditing(Side::LEFT, false);
    expect(TextStatus::of($text)->mode)->toBe('Read-only');
});

it('says nothing before the files were read', function () {
    $text = new TextComparison(Session::text('/a', '/b'));

    expect(TextStatus::of($text))->toEqual(new TextStatus)
        ->and(TextFileInfo::of($text, Side::LEFT))->toEqual(new TextFileInfo);
});

it('says what file each side has, and what the file is after a save', function () {
    $files = new ByteFiles;

    try {
        $left = $files->write("a\r\nb\r\n", 'left.txt');
        $right = $files->write("a\nb\r", 'right.txt');
        touch($left, 1_700_000_000);
        $text = new TextComparison(Session::text($left, $right));
        $text->load(new App\Text\Editing\EditableComparison(new App\Text\Saving\PairSource($left, $right)->read()));

        expect(TextFileInfo::of($text, Side::LEFT))->toEqual(new TextFileInfo(1_700_000_000, 6, 'Everything Else', 'Unicode (UTF-8)', 'DOS'))
            ->and(TextFileInfo::of($text, Side::RIGHT)->ending)->toBe('mixed');

        $text->editing->insert(Side::LEFT, App\Text\Editing\Position::inLine(0), 'xy');
        expect(TextFileInfo::of($text, Side::LEFT)->size)->toBe(6);

        $text->editing->save(Side::LEFT);
        expect(TextFileInfo::of($text, Side::LEFT)->size)->toBe(8)
            ->and(TextFileInfo::of($text, Side::LEFT)->modified)->toBeGreaterThan(1_700_000_000);
    } finally {
        $files->remove();
    }
});
