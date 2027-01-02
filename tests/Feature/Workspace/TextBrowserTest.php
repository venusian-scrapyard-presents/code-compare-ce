<?php

use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Sessions\TextFilter;
use App\Sessions\TextSettings;
use App\Text\Side;
use App\Text\Viewing\Ruler;
use App\Workspace\TextBrowser;
use App\Workspace\TextWork;
use App\Workspace\Workspace;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\StoredApp;

// A column is 10 points wide. Sections: rows 2 and 3, row 6 (left only), row 9 (only whitespace).
beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->tab = $this->workspace->start(Session::text('/left.php', '/right.php'));
    $this->text = $this->tab->content;
    $this->text->measure(new Ruler(10.0, 4), 15.0);
    $this->text->load(EditedPairs::aligned([
        'first line|first line', '|', '$count = 1;|$count = 2;', 'foo(bar)|foo(baz)', "\tindented|\tindented",
        'short|short', 'only here|~', 'a longer line of text|a longer line of text', 'x|x', 'y  z|y z', 'last|last',
    ]));
    $this->text->see(5.0, 100.0);
    $this->browser = new TextBrowser($this->workspace, $this->tab);
    $this->caret = fn () => [$this->text->selection->row, $this->text->selection->offset];
    $this->ends = fn () => $this->text->selection->ends();
    $this->rows = fn () => $this->text->selection->rows($this->text->rows);
});

afterEach(fn () => StoredApp::end($this));

it('places the caret where a line is clicked, on that side', function () {
    $this->browser->press(Side::RIGHT, 2.5, 34.0);
    expect(($this->caret)())->toBe([2, 3])
        ->and($this->text->selection->side)->toBe(Side::RIGHT)
        ->and($this->text->selection->isEmpty())->toBeTrue();

    // Past the end of a line, and below the last row.
    $this->browser->press(Side::LEFT, 5.5, 900.0);
    expect(($this->caret)())->toBe([5, 5]);

    $this->browser->press(Side::LEFT, 400.0, 0.0);
    expect(($this->caret)())->toBe([10, 0]);
});

it('selects from the caret to a click with Shift, and by dragging', function () {
    $this->browser->press(Side::LEFT, 2.0, 10.0);
    $this->browser->press(Side::LEFT, 3.0, 30.0, extend: true);
    expect(($this->ends)())->toBe([[2, 1], [3, 3]]);

    $this->browser->press(Side::LEFT, 3.0, 30.0);
    $this->browser->drag(0.5, 50.0);
    expect(($this->ends)())->toBe([[0, 5], [3, 3]])
        ->and(($this->caret)())->toBe([0, 5]);
});

it('selects the word, the spaces or the symbol that is double-clicked', function (float $height, float $x, array $ends) {
    $this->browser->press(Side::LEFT, $height, $x, clicks: 2);

    expect(($this->ends)())->toBe($ends);
})->with([
    'a word' => [2.0, 28.0, [[2, 1], [2, 6]]],
    'the last letter of a word' => [2.0, 58.0, [[2, 1], [2, 6]]],
    'a symbol after a word' => [3.0, 31.0, [[3, 3], [3, 4]]],
    'spaces' => [9.0, 12.0, [[9, 1], [9, 3]]],
    'past the end' => [3.0, 500.0, [[3, 7], [3, 8]]],
]);

it('goes on by words after a double-click', function () {
    $this->browser->press(Side::LEFT, 7.0, 35.0, clicks: 2);
    $this->browser->drag(7.0, 105.0);
    expect(($this->ends)())->toBe([[7, 2], [7, 13]]);

    // Back past where it began, the first word stays selected.
    $this->browser->drag(7.0, 5.0);
    expect(($this->ends)())->toBe([[7, 0], [7, 8]])
        ->and(($this->caret)())->toBe([7, 0]);
});

it('selects rows in the gutter, also adding and extending', function () {
    $this->browser->pressRow(Side::LEFT, 3.0);
    $this->browser->drag(5.0, 0.0);
    expect(($this->rows)())->toBe([3, 4, 5]);

    $this->browser->pressRow(Side::LEFT, 8.0, toggle: true);
    expect(($this->rows)())->toBe([3, 4, 5, 8]);

    $this->browser->pressRow(Side::LEFT, 9.0, extend: true);
    expect(($this->rows)())->toBe([3, 4, 5, 8, 9]);

    // A click in the text ends it.
    $this->browser->press(Side::LEFT, 1.0, 0.0);
    expect(($this->rows)())->toBe([]);
});

it('selects the section that is double-clicked in the gutter, and drags on by sections', function () {
    $this->browser->pressRow(Side::LEFT, 3.0, clicks: 2);
    expect(($this->rows)())->toBe([2, 3]);

    $this->browser->drag(6.0, 0.0);
    expect(($this->rows)())->toBe([2, 3, 4, 5, 6]);

    $this->browser->pressRow(Side::LEFT, 4.0, clicks: 2);
    expect(($this->rows)())->toBe([4]);
});

it('keeps a selection for a menu opened on it, and otherwise places the caret', function () {
    $this->browser->press(Side::LEFT, 2.0, 28.0, clicks: 2);
    $this->browser->pressForMenu(Side::LEFT, 2.0, 30.0, isInGutter: false);
    expect(($this->ends)())->toBe([[2, 1], [2, 6]]);

    $this->browser->pressForMenu(Side::LEFT, 4.0, 40.0, isInGutter: false);
    expect(($this->ends)())->toBe([[4, 1], [4, 1]]);

    $this->browser->pressForMenu(Side::LEFT, 4.0, 0.0, isInGutter: true);
    expect(($this->rows)())->toBe([4]);
});

it('moves the caret by characters and words, and over the ends of lines', function () {
    $this->browser->press(Side::LEFT, 2.0, 0.0);
    $this->browser->left();
    expect(($this->caret)())->toBe([1, 0]);

    $this->browser->left();
    expect(($this->caret)())->toBe([0, 10]);

    $this->browser->left(byWord: true);
    expect(($this->caret)())->toBe([0, 6]);

    $this->browser->right(byWord: true);
    $this->browser->right();
    expect(($this->caret)())->toBe([1, 0]);

    $this->browser->right();
    $this->browser->right();
    expect(($this->caret)())->toBe([2, 1]);
});

it('goes to an end of a selection when an arrow is pressed', function () {
    $this->browser->press(Side::LEFT, 2.0, 28.0, clicks: 2);
    $this->browser->left();
    expect(($this->ends)())->toBe([[2, 1], [2, 1]]);

    $this->browser->press(Side::LEFT, 2.0, 28.0, clicks: 2);
    $this->browser->right();
    expect(($this->caret)())->toBe([2, 6]);
});

it('extends the selection with Shift and any key that moves', function () {
    $this->browser->press(Side::LEFT, 2.0, 10.0);
    $this->browser->right(extend: true, byWord: true);
    expect(($this->ends)())->toBe([[2, 1], [2, 6]]);

    $this->browser->lineEnd(extend: true);
    expect(($this->ends)())->toBe([[2, 1], [2, 11]]);

    $this->browser->move(1, extend: true);
    expect(($this->ends)())->toBe([[2, 1], [3, 8]]);

    $this->browser->documentStart(extend: true);
    expect(($this->ends)())->toBe([[0, 0], [2, 1]]);
});

it('keeps how far across the caret was over shorter lines', function () {
    $this->browser->press(Side::LEFT, 3.0, 70.0);
    $this->browser->move(1);
    expect(($this->caret)())->toBe([4, 4]);

    $this->browser->move(1);
    expect(($this->caret)())->toBe([5, 5]);

    $this->browser->move(2);
    expect(($this->caret)())->toBe([7, 7]);

    $this->browser->left();
    $this->browser->move(-1);
    expect(($this->caret)())->toBe([6, 6]);
});

it('goes by pages, and to the ends of the text', function () {
    $this->browser->press(Side::LEFT, 0.0, 0.0);
    $this->browser->page(1);
    expect(($this->caret)())->toBe([4, 0])
        ->and($this->text->viewport->top)->toBe(0.0);

    $this->browser->page(1);
    expect($this->text->viewport->top)->toBe(4.0);

    $this->browser->documentEnd();
    expect(($this->caret)())->toBe([10, 4])
        ->and($this->text->viewport->top)->toBe(6.0);
});

it('scrolls sideways to keep the caret in sight', function () {
    $this->browser->press(Side::LEFT, 7.0, 0.0);
    $this->browser->lineEnd();
    expect($this->text->across->top)->toBe(120.0);

    $this->browser->lineStart();
    expect($this->text->across->top)->toBe(0.0);
});

it('goes over to the other side at the same height and as far across', function () {
    $this->browser->press(Side::LEFT, 6.0, 40.0);
    $this->browser->goTo(Side::RIGHT);

    // That side has a gap there.
    expect(($this->caret)())->toBe([6, 0])->and($this->text->selection->side)->toBe(Side::RIGHT);

    $this->browser->press(Side::RIGHT, 7.0, 40.0);
    $this->browser->goTo(Side::LEFT);
    expect(($this->caret)())->toBe([7, 4]);
});

it('goes from section to section, selecting each whole, and says when there are no more', function () {
    $this->browser->goToSection(1);
    expect(($this->rows)())->toBe([2, 3])->and(($this->caret)())->toBe([2, 0]);

    $this->browser->goToSection(1);
    expect(($this->rows)())->toBe([6])
        ->and($this->text->viewport->top)->toBe(3.0);

    $this->browser->goToSection(1);
    $this->browser->goToSection(1);
    expect(($this->rows)())->toBe([9])
        ->and($this->text->notice)->toBe('There are no more differences below.');

    $this->browser->goToSection(-1);
    expect(($this->rows)())->toBe([6])->and($this->text->notice)->toBeNull();
});

it('scrolls to a section only when it cannot be seen with some rows around it', function () {
    $this->text->see(9.0, 100.0);
    $this->browser->goToSection(1);
    expect($this->text->viewport->top)->toBe(0.0);

    $this->browser->goToSection(1);
    expect($this->text->viewport->top)->toBe(2.0);
});

it('goes from difference to difference with the caret, and selects nothing', function () {
    $this->browser->goToDifference(1);
    expect(($this->caret)())->toBe([2, 9])->and($this->text->selection->isEmpty())->toBeTrue();

    $this->browser->goToDifference(1);
    expect(($this->caret)())->toBe([3, 6]);

    $this->browser->goToDifference(-1);
    $this->browser->goToDifference(-1);
    expect(($this->caret)())->toBe([2, 9])
        ->and($this->text->notice)->toBe('There are no more differences above.');
});

it('puts a difference that is out of sight sideways in the middle', function () {
    $line = str_repeat('x', 60);
    $this->text->load(EditedPairs::aligned(["{$line}a|{$line}b"]));
    $this->browser->goToDifference(1);

    expect($this->text->across->top)->toBe(520.0);
});

it('selects every line that is shown, and the section of the caret', function () {
    $this->workspace->changeSession($this->tab, $this->text->session->with(new TextSettings(filter: TextFilter::DIFFERENCES)));
    $this->browser->selectAll();
    expect(($this->rows)())->toBe([2, 3, 6, 9]);

    $this->browser->press(Side::LEFT, $this->text->rows->topOf(3), 0.0);
    $this->browser->selectSection();
    expect(($this->rows)())->toBe([2, 3]);
});

it('selects whole lines by click and arrow while full edit is off', function () {
    $this->browser->press(Side::LEFT, 2.0, 30.0);
    $this->browser->switchFullEdit();
    expect(($this->rows)())->toBe([2]);

    $this->browser->press(Side::LEFT, 4.0, 30.0);
    $this->browser->press(Side::LEFT, 6.0, 30.0, extend: true);
    expect(($this->rows)())->toBe([4, 5, 6]);

    $this->browser->press(Side::LEFT, 9.0, 30.0, toggle: true);
    expect(($this->rows)())->toBe([4, 5, 6, 9]);

    $this->browser->move(-1);
    $this->browser->move(-1, extend: true);
    expect(($this->rows)())->toBe([7, 8]);

    $this->browser->switchFullEdit();
    expect($this->text->selection->isEmpty())->toBeTrue()->and(($this->caret)())->toBe([7, 0]);
});

it('jumps to a row three rows below the top, or to the nearest that is shown', function () {
    $this->browser->jump(6);
    expect(($this->caret)())->toBe([6, 0])->and($this->text->viewport->top)->toBe(3.0);

    $this->workspace->changeSession($this->tab, $this->text->session->with(new TextSettings(filter: TextFilter::DIFFERENCES)));
    $this->browser->jump(8);
    expect(($this->caret)())->toBe([6, 0]);
});

it('stops at the end of what is laid out of a very long line, and then at its real end', function () {
    $this->text->measure(new Ruler(10.0, 4, limit: 20), 15.0);
    $line = str_repeat('x', 50);
    $this->text->load(EditedPairs::aligned(["{$line}|{$line}", 'b|b']));
    $this->browser->press(Side::LEFT, 0.0, 190.0);
    $this->browser->right();
    expect(($this->caret)())->toBe([0, 20]);

    $this->browser->right();
    expect(($this->caret)())->toBe([0, 50]);

    $this->browser->left();
    expect(($this->caret)())->toBe([0, 20]);
});

it('does nothing where a filter shows no row', function () {
    $this->workspace->changeSession($this->tab, $this->text->session->with(new TextSettings(filter: TextFilter::NONE)));
    $before = ($this->caret)();

    $this->browser->press(Side::LEFT, 0.0, 30.0);
    $this->browser->pressRow(Side::LEFT, 0.0);
    $this->browser->drag(3.0, 0.0);
    $this->browser->move(1);
    $this->browser->right();
    $this->browser->documentEnd();
    $this->browser->selectAll();
    $this->browser->goToSection(1);

    expect(($this->caret)())->toBe($before);
});

it('does nothing before the files were read', function () {
    $tab = $this->workspace->start(Session::text('/a', '/b'));
    $browser = new TextBrowser($this->workspace, $tab);
    $browser->press(Side::LEFT, 0.0, 0.0);
    $browser->pressForMenu(Side::LEFT, 0.0, 0.0, isInGutter: true);
    $browser->move(1);
    $browser->left();
    $browser->jump(3);
    $browser->goTo(Side::RIGHT);

    expect($tab->content->selection)->toBeNull();
});

it('compares other files that are typed or dropped, and refuses what is no file', function () {
    $files = new ByteFiles;

    try {
        [$one, $two] = [$files->write('1', 'one.txt'), $files->write('2', 'two.txt')];
        $this->browser->compare(Side::LEFT, " {$one} ");
        expect($this->tab->content->session->left)->toBe($one)
            ->and($this->tab->content->session->right)->toBe('/right.php')
            ->and($this->tab->content->wanted)->toBe(TextWork::READ);

        $this->browser->drop(Side::RIGHT, [$one, $two]);
        expect([$this->tab->content->session->left, $this->tab->content->session->right])->toBe([$one, $two]);

        $this->browser->drop(Side::RIGHT, [$one]);
        expect($this->tab->content->session->right)->toBe($one);

        $this->browser->drop(Side::RIGHT, [$files->path]);
        expect($this->tab->content->session->right)->toBe($one)
            ->and($this->tab->content->notice)->toStartWith('Drop one file');
    } finally {
        $files->remove();
    }
});
