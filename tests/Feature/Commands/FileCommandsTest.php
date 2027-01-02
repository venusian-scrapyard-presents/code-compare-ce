<?php

use App\Commands\FolderCommands;
use App\Commands\Registry;
use App\Folders\ContentResult;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Transfers\Structure;
use App\Gigs\OpenOutside;
use App\Sessions\Session;
use App\Text\Reporting\Format;
use App\Workspace\FolderBrowser;
use App\Workspace\FolderDialog;
use App\Workspace\Forms\TouchForm;
use App\Workspace\Leaving;
use App\Workspace\SavedRows;
use App\Workspace\TabKind;
use App\Workspace\TextSaver;
use App\Workspace\UnsavedText;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TransferApp;

/*
 * Each command on the selected files, from the menu to the disk and back to the rows, with real files and a user
 * who fills in the forms here.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->it = new TransferApp;
    $this->folders = $this->it->folders;
    $this->asks = $this->it->asks;
    $this->commands = new Registry($this->it->workspace)->add(
        ...FolderCommands::all($this->it->contents, $this->it->transfers, $this->it->deletions), ...$this->it->files->all(),
    );
    $this->can = fn (string $command): bool => $this->commands->isEnabled("folders.{$command}");
    $this->run = function (string $command): object {
        expect($this->commands->run("folders.{$command}"))->toBeTrue();
        $this->it->settle();

        return $this;
    };

    // Run a command, fill in its form, agree to it, and wait until the rows are right again.
    $this->carryOut = function (string $command, ?Closure $fill = null): void {
        ($this->run)($command);
        $fill && $fill($this->asks->form);
        $this->it->settle();
        expect($this->asks->form->canStart())->toBeTrue();
        $this->asks->answer(true);
        $this->it->settle();
    };
    $this->shown = fn (): array => MemoryFolders::shown($this->it->comparison()->tree);
    $this->line = fn (): string => array_last($this->it->comparison()->runs)->line();
});

afterEach(function () {
    $this->it->remove();
    StoredApp::end($this);
});

it('can do nothing with nothing selected, but make a folder', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->it->open();
    $enabled = array_filter(
        ['open-default', 'open-application', 'reveal', 'compare-to', 'copy-to-folder', 'move-to-folder', 'rename', 'attributes', 'touch', 'exclude', 'new-folder', 'copy-filename', 'ignored', 'file-compare-report', 'update-right', 'mirror-left'],
        $this->can,
    );

    expect(array_values($enabled))->toBe(['new-folder']);
});

it('copies the paths of what is selected, those on the left first', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'one');
    $this->folders->write('right/b.txt', 'one');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    ($this->run)('copy-filename');

    expect($this->it->clipboard->read())->toBe(implode("\n", array_map($this->folders->at(...), ['left/a.txt', 'right/a.txt', 'right/b.txt'])));
});

it('hands what is selected to the desktop, and says what went wrong there', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $path = $this->folders->at('left/a.txt');

    ($this->run)('open-default');
    ($this->run)('reveal');
    $this->asks->application = null;
    ($this->run)('open-application');
    $this->asks->application = '/Applications/Editor.app';
    $this->it->opened->answer = 'It is not there.';
    ($this->run)('open-application');

    expect($this->it->opened->gigs)->toEqual([new OpenOutside([$path]), new OpenOutside([$path], shows: true), new OpenOutside([$path], '/Applications/Editor.app')])
        ->and($this->it->comparison()->notice)->toBe('It is not there.');
});

it('compares one item with the next that is clicked, in a tab of its own', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/src/b.txt', 'two');
    $tab = $this->it->open();
    $browser = new FolderBrowser($this->it->workspace, $tab);
    $this->it->select(Side::LEFT, 'a.txt');
    ($this->run)('compare-to');
    expect($tab->content->notice)->toContain('Click the file to compare “a.txt” with');

    $browser->compareNext($this->it->row('src'), Side::RIGHT);
    expect($tab->content->notice)->toContain('A file and a folder cannot be compared')->and($this->it->workspace->active)->toBe($tab);

    $browser->compareNext($this->it->row('a.txt'), Side::LEFT);
    expect($tab->content->notice)->toContain('the same item');

    $browser->compareNext($this->it->row('a.txt'), Side::RIGHT);
    expect($tab->content->notice)->toContain('nothing on that side');

    $browser->compareNext($this->it->row('src/b.txt'), Side::RIGHT);
    $session = $this->it->workspace->active->content->session;
    expect($this->it->workspace->active->kind())->toBe(TabKind::TEXT)
        ->and([$session->left, $session->right])->toBe([$this->folders->at('left/a.txt'), $this->folders->at('right/src/b.txt')])
        ->and($tab->content->comparesNext)->toBeNull();
});

it('compares two folders in a folder comparison, and waits no more once that is left', function () {
    $this->folders->folder('left/one');
    $this->folders->folder('left/two');
    $tab = $this->it->open();
    $browser = new FolderBrowser($this->it->workspace, $tab);
    $this->it->select(Side::LEFT, 'one');
    ($this->run)('compare-to');
    $browser->leaveComparing();
    expect([$tab->content->comparesNext, $tab->content->notice])->toBe([null, null]);

    ($this->run)('compare-to');
    $browser->compareNext($this->it->row('two'), Side::LEFT);
    expect($this->it->workspace->active->kind())->toBe(TabKind::FOLDERS)
        ->and($this->it->workspace->active->content->session->right)->toBe($this->folders->at('left/two'));
});

it('renames a pair of files on both sides, and selects it under its new name', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('right/src/a.txt', 'one');
    $this->it->open();
    $this->it->comparison()->selection->select($this->it->row('src/a.txt'));
    ($this->carryOut)('rename', function ($form) {
        expect($form->mask)->toBe('a.txt')->and($form->isOfOne())->toBeTrue()->and($form->canStart())->toBeFalse();
        $form->mask = 'b.txt';
    });

    expect($this->folders->contents('left'))->toBe(['src/' => '/', 'src/b.txt' => 'one'])
        ->and($this->folders->contents('right'))->toBe(['src/' => '/', 'src/b.txt' => 'one'])
        ->and(($this->shown)())->toBe(['src', '  b.txt'])
        ->and($this->it->selected())->toBe(['src/b.txt'])
        ->and(($this->line)())->toBe('Renamed 2 items.');
});

it('renames several by a mask or a pattern', function (Closure $fill, array $names) {
    foreach (['abc1.txt', 'abc2.txt'] as $name) {
        $this->folders->write("left/{$name}", $name);
    }

    $this->it->open();
    $this->it->select(Side::LEFT, 'abc1.txt', 'abc2.txt');
    ($this->carryOut)('rename', $fill);

    expect($this->folders->contents('left'))->toBe($names);
})->with([
    'a mask' => [function ($form) {
        expect($form->mask)->toBe('abc?.txt');
        $form->mask = 'xyz?.bak';
    }, ['xyz1.bak' => 'abc1.txt', 'xyz2.bak' => 'abc2.txt']],
    'a pattern' => [function ($form) {
        [$form->usesPattern, $form->pattern, $form->replacement] = [true, '^abc(\d)', 'n$1'];
    }, ['n1.txt' => 'abc1.txt', 'n2.txt' => 'abc2.txt']],
]);

it('does not let names be given that clash or are none', function (Closure $fill, string $problem) {
    foreach (['a1.txt', 'a2.txt', 'there.txt'] as $name) {
        $this->folders->write("left/{$name}", $name);
    }

    $this->it->open();
    $this->it->select(Side::LEFT, 'a1.txt', 'a2.txt');
    ($this->run)('rename');
    $fill($this->asks->form);

    expect($this->asks->form->problem())->toContain($problem)->and($this->asks->form->canStart())->toBeFalse();
})->with([
    'two alike' => [fn ($form) => $form->mask = 'same.txt', 'Two items in one folder'],
    'empty' => [fn ($form) => $form->mask = '', 'cannot be empty'],
    'a path' => [fn ($form) => $form->mask = 'b/?', 'cannot have a “/”'],
    'no pattern' => [fn ($form) => [$form->usesPattern, $form->pattern] = [true, '('], 'no regular expression'],
]);

it('does not let a name be given that is there, in whatever letters', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/There.txt', 'mine');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    ($this->run)('rename');
    $this->asks->form->mask = 'there.TXT';

    expect($this->asks->form->problem())->toBe('There is something named “there.TXT” already.');
});

it('renames a folder after what is in it, when both are selected', function () {
    $this->folders->write('left/src/a', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src', 'src/a');
    ($this->carryOut)('rename', function ($form) {
        [$form->usesPattern, $form->pattern, $form->replacement] = [true, '$', '2'];
    });

    expect($this->folders->contents('left'))->toBe(['src2/' => '/', 'src2/a2' => 'one']);
});

it('changes nothing when a form is cancelled', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    ($this->run)('rename');
    $this->asks->form->mask = 'b.txt';
    $this->asks->answer(false);
    $this->it->settle();

    expect($this->folders->contents('left'))->toBe(['a.txt' => 'one'])->and($this->it->workers->gigs)->toBe([]);
});

it('changes the attributes that are touched, and tells those apart that only some have', function () {
    chmod($this->folders->write('left/a.sh', 'one'), 0644);
    chmod($this->folders->write('left/b.sh', 'one'), 0700);
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.sh', 'b.sh');
    ($this->carryOut)('attributes', function ($form) {
        expect([$form->has(0400), $form->has(0100), $form->has(0002)])->toBe([true, null, false])->and($form->canStart())->toBeFalse();
        $form->set(0100, true);
        $form->set(0200, false);
    });
    clearstatcache();

    expect(array_map(fn (string $name) => fileperms($this->folders->at("left/{$name}")) & 0777, ['a.sh', 'b.sh']))->toBe([0544, 0500]);
});

it('offers the time it is now as the rows show times', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $form = fn (string $zone) => new TouchForm($this->it->comparison()->tree, $this->it->comparison()->picked(), new DateTimeZone($zone), new DateTimeImmutable('2027-01-01 06:05:54 UTC'));

    expect($form('America/New_York')->time)->toBe('2027-01-01 01:05:54')
        ->and($form('UTC')->time)->toBe('2027-01-01 06:05:54')
        ->and($form('America/New_York')->items()[0]->alteration->time)->toBe($form('UTC')->items()[0]->alteration->time);
});

it('gives files a time that is typed, in the zone the rows are shown in', function (string $typed, ?string $time) {
    $path = $this->folders->write('left/a.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    ($this->run)('touch');
    $this->asks->form->time = $typed;
    expect($this->asks->form->canStart())->toBe(! is_null($time));

    $this->asks->answer(true);
    $this->it->settle();
    clearstatcache();
    expect(filemtime($path))->toBe(is_null($time) ? 1_000_000 : new DateTimeImmutable($time, new DateTimeZone('America/New_York'))->getTimestamp());
})->with([
    ['2026-05-04 03:02:01', '2026-05-04 03:02:01'], [' 2026-05-04 ', '2026-05-04 00:00:00'],
    ['2026-02-31', null], ['yesterday', null], ['', null],
]);

it('gives files the time of the other side, where there is one', function () {
    $this->folders->write('left/a.txt', 'one', 5000);
    $this->folders->write('right/a.txt', 'one', 9000);
    $this->folders->write('left/mine.txt', 'one', 5000);
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt', 'mine.txt');
    ($this->carryOut)('touch', function ($form) {
        expect($form->hasOther())->toBeTrue();
        $form->takesOther = true;
    });
    clearstatcache();

    expect([filemtime($this->folders->at('left/a.txt')), filemtime($this->folders->at('left/mine.txt'))])->toBe([9000, 5000])
        ->and($this->it->row('a.txt')->status)->toBe(Status::SAME);
});

it('makes a folder in the open one that is selected, and otherwise beside what is', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('right/src/a.txt', 'one');
    $this->folders->write('left/mine/b.txt', 'one');
    $this->it->open();

    $this->it->select(Side::LEFT, 'src');
    ($this->carryOut)('new-folder', fn ($form) => $form->name = 'inside');
    $this->it->comparison()->selection->select($this->it->row('src/a.txt'));
    ($this->carryOut)('new-folder', fn ($form) => $form->name = 'beside');
    $this->it->select(Side::LEFT, 'mine/b.txt');
    ($this->carryOut)('new-folder', function ($form) {
        expect($form->offered)->toBe([Side::LEFT]);
        $form->name = 'here';
    });
    $this->it->comparison()->selection->clear();
    ($this->carryOut)('new-folder', fn ($form) => $form->name = 'top');

    $made = fn (string $side) => array_values(array_filter(array_keys($this->folders->contents($side)), fn (string $path) => preg_match('~(inside|beside|here|top)/$~', $path) === 1));
    expect($made('left'))->toEqualCanonicalizing(['src/inside/', 'src/beside/', 'mine/here/', 'top/'])
        ->and($made('right'))->toEqualCanonicalizing(['src/beside/', 'top/'])
        ->and($this->it->selected())->toBe(['top']);
});

it('makes no folder of a name that is there', function () {
    $this->folders->folder('right/src');
    $this->it->open();
    ($this->run)('new-folder');
    $form = $this->asks->form;
    $form->name = 'SRC';
    expect($form->problem())->toContain('on the right already')->and($form->canStart())->toBeFalse();

    $form->choose(Side::RIGHT, false);
    expect($form->canStart())->toBeTrue();
});

it('leaves out what is excluded, and remembers it with the session', function () {
    foreach (['a.log', 'src/a.log', 'src/b.txt'] as $name) {
        $this->folders->write("left/{$name}", 'one');
    }

    $this->it->open();
    $this->it->select(Side::LEFT, 'src/a.log');
    ($this->run)('exclude');
    $form = $this->asks->form;
    expect(array_column($form->choices(), 1))->toBe(['This item alone', 'Everything named “a.log”', 'Every file that ends in “.log”'])
        ->and($form->masks())->toBe('-./src/a.log');

    $this->asks->answer(true);
    expect(($this->shown)())->toBe(['src', '  b.txt', 'a.log'])
        ->and($this->it->comparison()->session->settings->filters->names->typed())->toBe('-./src/a.log')
        ->and($this->it->selected())->not->toContain('src/a.log')
        ->and($this->folders->contents('left'))->toHaveKey('src/a.log');
});

it('has what is ignored count as the same, and not once it is chosen again', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'two and more');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    ($this->run)('ignored');
    expect($this->it->row('a.txt')->status)->toBe(Status::SAME)->and($this->commands->isChecked('folders.ignored'))->toBeTrue();

    ($this->run)('ignored');
    expect($this->it->row('a.txt')->status)->toBe(Status::DIFFERENT)->and($this->commands->isChecked('folders.ignored'))->toBeFalse();
});

it('copies to a folder of the user\'s choice, and leaves the comparison as it is', function () {
    $this->folders->folder('out');
    $this->folders->write('left/src/deep/a.txt', 'one', 1_234_567);
    $this->folders->write('left/src/b.txt', 'two');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src/deep/a.txt', 'src/b.txt');
    ($this->carryOut)('copy-to-folder', function ($form) {
        expect($form->canStart())->toBeFalse();
        $form->goTo($this->folders->at('nowhere'));
        expect($form->problem())->toBe('There is no such folder.');
        $form->goTo($this->folders->at('out'));
    });

    expect($this->folders->contents('out'))->toBe(['b.txt' => 'two', 'deep/' => '/', 'deep/a.txt' => 'one'])
        ->and(filemtime($this->folders->at('out/deep/a.txt')))->toBe(1_234_567)
        ->and($this->folders->contents('left'))->toHaveCount(4)
        ->and(($this->line)())->toStartWith('Successfully copied 2 items.')
        ->and(array_last($this->it->comparison()->runs)->name())->toBe('Copy to “out”');
});

it('moves to a folder, taking away the folders that are empty then', function () {
    $this->folders->folder('out');
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/b.txt', 'two');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src');
    ($this->carryOut)('move-to-folder', function ($form) {
        $form->goTo($this->folders->at('out'));
        $form->layOut(Structure::NONE);
    });

    expect($this->folders->contents('out'))->toBe(['src/' => '/', 'src/deep/' => '/', 'src/deep/a.txt' => 'one'])
        ->and($this->folders->contents('left'))->toBe(['b.txt' => 'two'])
        ->and(($this->shown)())->toBe(['b.txt']);
});

it('shows what is copied into a folder that is being compared', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->folder('right/in');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    ($this->carryOut)('copy-to-folder', fn ($form) => $form->goTo($this->folders->at('right/in')));

    expect(($this->shown)())->toBe(['in', '  a.txt', 'a.txt']);
});

it('copies to a folder from one side only', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'one');
    $this->it->open();
    $this->it->comparison()->selection->select($this->it->row('a.txt'));
    expect(($this->can)('copy-to-folder'))->toBeFalse();

    $this->it->select(Side::RIGHT, 'a.txt');
    expect(($this->can)('copy-to-folder'))->toBeTrue()->and(($this->can)('move-to-folder'))->toBeTrue();
});

it('writes a report of the selected pairs to the file that is named', function () {
    foreach (['left' => 'one', 'right' => 'two'] as $side => $text) {
        $this->folders->write("{$side}/a.txt", $text);
    }

    $this->folders->write('left/mine.txt', 'one');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    ($this->run)('file-compare-report');
    expect($this->asks->form->pairs)->toBe([[$this->folders->at('left/a.txt'), $this->folders->at('right/a.txt')]]);

    $this->asks->form->format = Format::TEXT;
    $this->it->questions->answers = [$this->folders->at('report.txt')];
    $this->asks->answer(true);
    $this->it->settle();

    expect($this->it->questions->asked)->toBe(['path a report.txt'])
        ->and(file_get_contents($this->folders->at('report.txt')))->toContain("<      1  one\n>      1  two")
        ->and($this->it->comparison()->notice)->toBe('The report is in “report.txt”.');
});

it('makes both sides alike by a mirror, which deletes into the trash', function () {
    $this->folders->write('left/a.txt', 'new', 9000);
    $this->folders->write('right/a.txt', 'old', 1000);
    $this->folders->write('left/src/mine.txt', 'mine');
    $this->folders->write('right/gone/theirs.txt', 'theirs');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    ($this->run)('mirror-right');
    expect($this->asks->asked)->toBe([FolderDialog::SYNCHRONIZE])
        ->and([$this->asks->form->hasTrash, $this->asks->form->toTrash])->toBe([true, true]);

    $this->asks->answer(true);
    $this->it->settle();

    expect($this->folders->contents('right'))->toBe($this->folders->contents('left'))
        ->and($this->folders->contents('trash'))->not->toBe([])
        ->and($this->it->comparison()->tree->root->statuses())->toBe([Status::SAME])
        ->and($this->it->row('a.txt')->contentResult)->toBe(ContentResult::BINARY_SAME)
        ->and(($this->line)())->toStartWith('Mirror to Right: copied 3 items and deleted 2 items. Completed in ');
});

it('updates both sides and takes nothing away', function () {
    $this->folders->write('left/new.txt', 'left', 9000);
    $this->folders->write('right/new.txt', 'right', 1000);
    $this->folders->write('left/old.txt', 'left', 1000);
    $this->folders->write('right/old.txt', 'right', 9000);
    $this->folders->write('right/theirs.txt', 'theirs');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    ($this->carryOut)('update-both');

    expect($this->folders->contents('left'))->toBe(['new.txt' => 'left', 'old.txt' => 'right', 'theirs.txt' => 'theirs'])
        ->and($this->folders->contents('right'))->toBe($this->folders->contents('left'));
});

it('plans by what the files are now, not by what was shown', function () {
    $this->folders->write('left/a.txt', 'same');
    $this->folders->write('right/a.txt', 'same');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    $this->folders->write('left/a.txt', 'edited since', 2_000_000);
    ($this->carryOut)('update-right');

    expect($this->folders->contents('right'))->toBe(['a.txt' => 'edited since']);
});

it('begins nothing more once a synchronization is stopped', function () {
    foreach (range(1, 9) as $number) {
        $this->folders->write("left/{$number}.txt", 'one');
    }

    $this->folders->write('right/theirs.txt', 'theirs');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    ($this->run)('mirror-right');
    $this->it->workers->holds = true;
    $this->asks->answer(true);
    $this->it->settle();
    expect(($this->can)('rename'))->toBeFalse();

    $this->it->comparison()->stop();
    $this->it->workers->holds = false;
    $this->it->workers->release();
    $this->it->settle();

    expect($this->folders->contents('right'))->toHaveKey('theirs.txt')->toHaveCount(5)
        ->and(($this->line)())->toContain('stopped after it had copied 4 items');
});

it('says what could not be done, and does the rest', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt', 'b.txt');
    ($this->run)('rename');
    $this->asks->form->mask = 'new-?.txt';
    $this->folders->write('left/new-.txt', 'x');
    unlink($this->folders->at('left/a.txt'));
    $this->asks->form->mask = '?-new.txt';
    $this->asks->answer(true);
    $this->it->settle();
    $run = array_last($this->it->comparison()->runs);

    expect($run->line())->toBe('Renamed 1 of 2 items. 1 could not be done.')
        ->and($run->problems(5))->toBe(['Left: a.txt: It is not there any more.'])
        ->and($this->folders->contents('left'))->toHaveKey('b-new.txt');
});

it('says what is under way when its tab is to be closed', function () {
    $this->folders->write('left/a.txt', 'one');
    $tab = $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    ($this->run)('rename');
    $this->asks->form->mask = 'b.txt';
    $this->it->workers->holds = true;
    $this->asks->answer(true);
    $questions = $this->it->questions;
    $saver = new TextSaver($this->it->workspace, $questions, new SavedRows($this->it->workspace));
    new Leaving($this->it->workspace, $questions, new UnsavedText($this->it->workspace, $questions, $saver))->settle([$tab], fn () => null);

    expect($questions->asked)->toBe(['Stop “Rename”?']);
});

it('reads what is in a selected folder again before it plans', function () {
    $this->folders->write('left/src/deep/a.txt', 'same');
    $this->folders->write('right/src/deep/a.txt', 'same');
    $this->it->open();
    $this->it->comparison()->selection->select($this->it->row('src'));
    $this->folders->write('left/src/deep/a.txt', 'edited since', 2_000_000);
    ($this->carryOut)('update-right');

    expect($this->folders->contents('right')['src/deep/a.txt'])->toBe('edited since');
});

it('tells how far a synchronization is, and of each side what could not be done', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'one');
    $this->folders->write('right/theirs.txt', 'theirs');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    ($this->run)('mirror-right');
    $this->it->workers->holds = true;
    $this->asks->answer(true);
    $this->it->settle();
    $run = array_last($this->it->comparison()->runs);
    expect($run->line())->toStartWith('Mirror to Right: copying ')
        ->and($run->remaining())->toBe('3 remaining')
        ->and($run->isWorkingOn($this->it->row('a.txt')))->toBeTrue()
        ->and($run->isWorkingOn($this->it->row('theirs.txt')))->toBeFalse();

    unlink($this->folders->at('left/a.txt'));
    $this->folders->write('right/theirs.txt', 'edited since', 2_000_000);
    $this->it->workers->holds = false;
    $this->it->workers->release();
    $this->it->settle();

    expect($run->errors())->toBe('2 errors')
        ->and($run->problems(5))->toBe(['theirs.txt: It has changed since the folders were read.', 'a.txt: It is not there any more.'])
        ->and($this->folders->contents('right'))->toBe(['b.txt' => 'one', 'theirs.txt' => 'edited since']);
});

it('synchronizes no folder with itself', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->it->open();
    $this->it->workspace->changeSession($this->it->workspace->active, Session::folders($this->folders->at('left'), $this->folders->at('left')));
    $this->it->settle();
    $this->it->comparison()->selection->selectAll();
    ($this->run)('mirror-right');

    expect($this->asks->asked)->toBe([])->and($this->it->comparison()->notice)->toContain('cannot be made alike');
});
