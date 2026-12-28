<?php

use App\Drawing\Expander;
use App\Drawing\Format;
use App\Drawing\GutterMark;
use App\Drawing\Mark;
use App\Drawing\RowLook;
use App\Folders\ContentResult;
use App\Folders\Filters;
use App\Folders\NameFilter;
use App\Folders\ReadError;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Tree;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $this->folders = new MemoryFolders(
        ['same' => '1', 'left' => '1@5000', 'right' => '1', 'size' => '1', 'only' => '1', 'link' => '->x'],
        ['same' => '1', 'left' => '1', 'right' => '1@5000', 'size' => '2', 'link' => '->x', 'there' => '1'],
    );
    $this->look = function (Tree $tree, string $name, int $position = 0, ?Selection $selection = null, bool $hasFocus = true): RowLook {
        return RowLook::of(MemoryFolders::row($tree, $name), $position, $selection ?? new Selection($tree), $hasFocus, new Format('en_US', new DateTimeZone('UTC')));
    };
    $this->mark = fn (Tree $tree, string $name, Side $side) => Mark::of(MemoryFolders::row($tree, $name), $side);
});

it('colours a name by the status, as each side has it', function (string $name, ?string $left, ?string $right) {
    $look = ($this->look)($this->folders->readTree(), $name);

    foreach ([[$look->left, $left], [$look->right, $right]] as [$cell, $color]) {
        if (is_null($color)) {
            expect($cell->name)->toBeNull()->and($cell->mark)->toBeNull()->and($cell->size)->toBe('');
        } else {
            expect([$cell->name, $cell->nameColor, $cell->spot, $cell->extraColor])->toBe([$name, $color, $color, $color]);
        }
    }
})->with([
    ['same', 'same', 'same'],
    ['left', 'newer', 'older'],
    ['right', 'older', 'newer'],
    ['size', 'different', 'different'],
    ['only', 'orphan', null],
    ['there', null, 'orphan'],
]);

it('highlights a row across both panes and the gutter, whichever side is selected, and keeps the colour of the spot', function (?Side $side) {
    $tree = $this->folders->readTree();
    $selection = new Selection($tree);
    $selection->select(MemoryFolders::row($tree, 'size'), $side);
    $look = ($this->look)($tree, 'size', 1, $selection);

    foreach ([$look->left, $look->right] as $cell) {
        expect([$cell->background, $cell->nameColor, $cell->extraColor, $cell->spot])->toBe(['selection', 'text', 'text', 'different']);
    }

    expect($look->gutter)->toBe('selection')
        ->and(($this->look)($tree, 'only', 1, $selection)->gutter)->toBe('gutter');

    // The gap where a row has no file is highlighted with it.
    $selection->select(MemoryFolders::row($tree, 'only'), Side::LEFT);
    expect(($this->look)($tree, 'only', 1, $selection)->right->background)->toBe('selection');
})->with([Side::LEFT, Side::RIGHT, null]);

it('shows in the gutter that the contents of a row are being compared', function () {
    $tree = $this->folders->readTree();
    $row = MemoryFolders::row($tree, 'same');
    $tree->record($row, ContentResult::RULES_SAME);
    $look = fn (bool $isBusy) => RowLook::of($row, 0, new Selection($tree), true, new Format, $isBusy, 'Why');

    expect([$look(true)->result, $look(true)->note])->toBe([GutterMark::BUSY, null])
        ->and([$look(false)->result, $look(false)->note])->toBe([GutterMark::RULES_SAME, 'Why']);
});

it('selects the gutter with both sides, and shows when the view has not the keyboard', function () {
    $tree = $this->folders->readTree();
    $selection = new Selection($tree);
    $selection->selectAll();

    expect(($this->look)($tree, 'only', 0, $selection)->gutter)->toBe('selection')
        ->and(($this->look)($tree, 'only', 0, $selection)->right->background)->toBe('selection')
        ->and(($this->look)($tree, 'only', 0, $selection, hasFocus: false)->left->background)->toBe('selection-unfocused');
});

it('stripes every other row', function () {
    $tree = $this->folders->readTree();

    expect(($this->look)($tree, 'same', 4)->left->background)->toBe('window')
        ->and(($this->look)($tree, 'same', 5)->right->background)->toBe('stripe');
});

it('paints a side the filter leaves out in its own colours', function () {
    $folders = new MemoryFolders(['a.txt' => '1'], ['a.md' => '1']);
    $tree = $folders->readTree(new Settings(ignoreExtensions: true), new Filters(names: NameFilter::parse('-*.md')));
    $look = ($this->look)($tree, 'a.txt', 1);

    expect([$look->right->nameColor, $look->right->background])->toBe(['filtered', 'filtered-background'])
        ->and($look->left->background)->toBe('stripe');
});

it('shows a folder in the plain colour, with its size and time in their own', function () {
    $tree = new MemoryFolders(['src' => ['a' => '1200'], 'mine' => []], ['src' => ['a' => '7']])->readTree();
    $look = ($this->look)($tree, 'src');

    expect([$look->left->nameColor, $look->left->extraColor, $look->left->size, $look->right->size, $look->left->spot])
        ->toBe(['text', 'folder-extra', '1,200', '7', null])
        ->and(($this->look)($tree, 'mine')->left->nameColor)->toBe('orphan');
});

it('puts the colours of what is beneath a folder in its mark, as each side has them', function () {
    $tree = new MemoryFolders(
        ['same' => ['a' => '1'], 'mixed' => ['deep' => ['new' => '1@5000'], 'old' => '1', 'mine' => '1'], 'theirs' => []],
        ['same' => ['a' => '1'], 'mixed' => ['deep' => ['new' => '1'], 'old' => '1@5000'], 'theirs' => ['b' => '1']],
    )->readTree();

    expect(($this->mark)($tree, 'same', Side::LEFT))->toEqual(new Mark(isFolder: true))
        ->and(($this->mark)($tree, 'mixed', Side::LEFT)->colors)->toBe(['newer', 'older', 'orphan'])
        ->and(($this->mark)($tree, 'mixed', Side::RIGHT)->colors)->toBe(['older', 'newer'])
        ->and(($this->mark)($tree, 'theirs', Side::LEFT)->colors)->toBe([])
        ->and(($this->mark)($tree, 'theirs', Side::RIGHT)->colors)->toBe(['orphan']);
});

it('changes the mark of a closed folder when a file deep inside changes status', function () {
    $tree = new MemoryFolders(['a' => ['b' => ['c' => ['f' => '1']]]], ['a' => ['b' => ['c' => ['f' => '1']]]])->readTree();
    $before = ($this->look)($tree, 'a');
    $tree->record(MemoryFolders::row($tree, 'a/b/c/f'), ContentResult::BINARY_DIFFERENT);

    expect($before->left->mark->colors)->toBe([])
        ->and(($this->look)($tree, 'a')->left->mark->colors)->toBe(['different'])
        ->and(($this->look)($tree, 'a'))->not->toEqual($before);
});

it('is hollow while something beneath is unknown, and yellow when it is not going to be read', function () {
    $folders = new MemoryFolders(['a' => ['b' => ['f' => '1']]], ['a' => ['b' => ['f' => '1']]]);
    $tree = $folders->tree();
    $folders->answer($tree, $tree->nextReads(1)[0]);
    $waiting = ($this->look)($tree, 'a')->left;
    $reading = $tree->nextReads(1)[0];

    expect([$waiting->mark->isHollow, $waiting->mark->colors, $waiting->expander])->toBe([true, [], Expander::CLOSED])
        ->and(($this->look)($tree, 'a')->left->expander)->toBe(Expander::BUSY);

    $tree->stop();
    $stopped = ($this->look)($tree, 'a')->left;
    expect([$stopped->mark->isHollow, $stopped->mark->colors])->toBe([false, ['folder-not-scanned']])
        ->and($reading->row)->toBe(MemoryFolders::row($tree, 'a')->id);
});

it('shows an orphan folder nobody has read as an orphan', function () {
    $tree = new MemoryFolders(['mine' => ['f' => '1']], [])->readTree();

    expect(($this->mark)($tree, 'mine', Side::LEFT)->colors)->toBe(['orphan'])
        ->and(($this->mark)($tree, 'mine', Side::LEFT)->isHollow)->toBeFalse();
});

it('has a control to open a folder that holds something, and shows when it is open', function () {
    $tree = new MemoryFolders(['full' => ['f' => '1'], 'empty' => [], 'file' => '1'], ['full' => ['f' => '1'], 'empty' => []])->readTree();
    expect(($this->look)($tree, 'full')->left->expander)->toBe(Expander::CLOSED)
        ->and(($this->look)($tree, 'empty')->left->expander)->toBeNull()
        ->and(($this->look)($tree, 'file')->left->expander)->toBeNull();

    $tree->open(MemoryFolders::row($tree, 'full'));
    $cell = ($this->look)($tree, 'full')->right;
    expect($cell->expander)->toBe(Expander::OPEN)->and($cell->mark->isOpen)->toBeTrue();
});

it('marks a link, and a folder that could not be opened on that side with the reason', function () {
    $tree = new MemoryFolders(['bad' => ReadError::NOT_READABLE, 'link' => '->x'], ['bad' => ['f' => '1'], 'link' => '->x'])->readTree();
    $look = ($this->look)($tree, 'bad');

    expect(($this->mark)($tree, 'link', Side::LEFT)->isLink)->toBeTrue()
        ->and([$look->left->mark->hasError, $look->left->error])->toBe([true, 'The folder could not be opened.'])
        ->and([$look->right->mark->hasError, $look->right->error])->toBe([false, null]);
});

it('shows the result of a content comparison in the gutter, each in a way of its own', function () {
    $marks = array_map(GutterMark::of(...), array_column(ContentResult::cases(), null, 'name'));

    expect($marks['NOT_COMPARED'])->toBeNull()
        ->and($marks['BINARY_DIFFERENT'])->toBe($marks['IMPORTANT_DIFFERENCES'])
        ->and($marks['UNIMPORTANT_DIFFERENCES'])->not->toBe($marks['IMPORTANT_DIFFERENCES'])
        ->and($marks['NOT_COMPARABLE'])->toBe(GutterMark::FAILED);

    $tree = $this->folders->readTree();
    expect(($this->look)($tree, 'same')->result)->toBeNull();
    $tree->record(MemoryFolders::row($tree, 'same'), ContentResult::RULES_SAME);
    expect(($this->look)($tree, 'same')->result)->toBe(GutterMark::RULES_SAME);
});

it('has a colour in the config for everything it names', function () {
    $colors = require dirname(__DIR__, 3).'/config/colors.php';
    $named = [
        'text', 'window', 'stripe', 'selection', 'selection-unfocused', 'same', 'newer', 'older', 'different', 'orphan',
        'unknown', 'filtered', 'filtered-background', 'folder-extra', 'folder-not-scanned', 'gutter',
        ...array_map(fn (GutterMark $mark) => $mark->color(), GutterMark::cases()),
    ];

    expect(array_diff($named, array_keys($colors)))->toBe([]);
});
