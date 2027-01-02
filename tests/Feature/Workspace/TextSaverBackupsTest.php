<?php

use App\Sessions\AppSettings;
use App\Text\Saving\Backups;
use App\Text\Side;
use App\Workspace\SavedRows;
use App\Workspace\TextSaver;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

/*
 * Saving a side with the setting for backups, on real files: what is kept of the file that is replaced, when
 * nothing is, and what the user is told when a backup cannot be written.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts;
    $this->questions = $this->texts->questions;
    $this->settings = new AppSettings;
    $this->folder = $this->texts->files->at('backups');
    $this->backups = new Backups($this->folder, keep: 2);
    $this->saver = new TextSaver($this->texts->workspace, $this->questions, new SavedRows($this->texts->workspace), $this->settings, $this->backups);
    $this->results = [];
    $this->save = fn (Side $side = Side::LEFT) => $this->saver->save($this->tab, $side, function (bool $isSaved): void {
        $this->results[] = $isSaved;
    });
    $this->saveAs = fn (Side $side = Side::LEFT) => $this->saver->saveAs($this->tab, $side, function (bool $isSaved): void {
        $this->results[] = $isSaved;
    });
    $this->kept = fn (Side|string $of = Side::LEFT): array => array_map(
        file_get_contents(...),
        $this->backups->of(is_string($of) ? $of : $this->tab->content->path($of)),
    );
    $this->tab = $this->texts->open("a\n", "b\n");
});

afterEach(function () {
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('keeps no backup while the setting is off, and makes no folder for one', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    ($this->save)();

    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("xa\n")
        ->and($this->results)->toBe([true])
        ->and(file_exists($this->folder))->toBeFalse();
});

it('keeps what the file held from the save after the setting is turned on, and no longer once it is off', function () {
    $this->settings->rememberKeepsBackups(true);
    $this->texts->type($this->tab, Side::LEFT, 'x');
    ($this->save)();

    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("xa\n")
        ->and(($this->kept)())->toBe(["a\n"])
        ->and(($this->kept)(Side::RIGHT))->toBe([])
        ->and($this->tab->isChanged())->toBeFalse()
        ->and($this->tab->content->notice)->toBeNull()
        ->and($this->results)->toBe([true])
        ->and($this->questions->asked)->toBe([])
        ->and(scandir($this->texts->files->at('left')))->toBe(['.', '..', 'file.txt']);

    $this->settings->rememberKeepsBackups(false);
    $this->texts->type($this->tab, Side::LEFT, 'y');
    ($this->save)();

    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("yxa\n")
        ->and(($this->kept)())->toBe(["a\n"]);
});

it('keeps as many backups of a file as it is given to keep, the newest', function () {
    $this->settings->rememberKeepsBackups(true);

    foreach (['x', 'y', 'z'] as $typed) {
        $this->texts->type($this->tab, Side::LEFT, $typed);
        ($this->save)();
    }

    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("zyxa\n")
        ->and(($this->kept)())->toBe(["yxa\n", "xa\n"]);
});

it('keeps nothing where there is nothing to save', function () {
    $this->settings->rememberKeepsBackups(true);
    ($this->save)();

    expect($this->results)->toBe([true])
        ->and(($this->kept)())->toBe([])
        ->and(file_exists($this->backups->folderOf($this->tab->content->path(Side::LEFT))))->toBeFalse();
});

it('has nothing to keep where the save makes the file', function () {
    $this->settings->rememberKeepsBackups(true);
    $path = $this->tab->content->path(Side::LEFT);
    unlink($path);
    $this->tab->content->editing->checkFile(Side::LEFT);
    ($this->save)();

    expect(file_get_contents($path))->toBe("a\n")
        ->and(file_exists($this->folder))->toBeFalse();

    // Nor under a name that no file has yet.
    $new = $this->texts->files->at('new.txt');
    $this->questions->answers = [$new];
    ($this->saveAs)();

    expect(file_get_contents($new))->toBe("a\n")
        ->and($this->results)->toBe([true, true])
        ->and(file_exists($this->folder))->toBeFalse();
});

it('keeps the file that a save under another name replaces', function () {
    $this->settings->rememberKeepsBackups(true);
    $taken = $this->texts->files->write("theirs\n", 'taken.txt');
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->questions->answers = [$taken];
    ($this->saveAs)();

    expect(file_get_contents($taken))->toBe("xa\n")
        ->and(($this->kept)($taken))->toBe(["theirs\n"])
        ->and(($this->kept)($this->texts->files->at('left/file.txt')))->toBe([]);
});

it('keeps what another program wrote, and only once the user has said to replace it', function () {
    $this->settings->rememberKeepsBackups(true);
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");

    $this->questions->answers = ['Cancel'];
    ($this->save)();
    expect($this->questions->asked)->toBe(['Replace “file.txt”?'])
        ->and($this->texts->onDisk($this->tab, Side::LEFT))->toBe("theirs\n")
        ->and(($this->kept)())->toBe([])
        ->and($this->results)->toBe([false]);

    $this->questions->answers = ['Replace'];
    ($this->save)();
    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("xa\n")
        ->and(($this->kept)())->toBe(["theirs\n"])
        ->and($this->results)->toBe([false, true]);
});

it('does not save when the backup cannot be written, says why, and asks for another place', function () {
    $this->settings->rememberKeepsBackups(true);
    chmod($this->texts->files->folder('backups'), 0555);
    $this->texts->type($this->tab, Side::LEFT, 'x');

    $this->questions->answers = [null];
    ($this->save)();
    expect($this->questions->asked)->toBe(['path file.txt'])
        ->and($this->tab->content->notice)->toContain('could not be saved: its backup could not be written')
        ->and($this->tab->content->notice)->toContain($this->folder)
        ->and($this->texts->onDisk($this->tab, Side::LEFT))->toBe("a\n")
        ->and(scandir($this->texts->files->at('left')))->toBe(['.', '..', 'file.txt'])
        ->and(scandir($this->folder))->toBe(['.', '..'])
        ->and($this->tab->content->editing->comparison->left->toBytes())->toBe("xa\n")
        ->and($this->tab->isChanged())->toBeTrue()
        ->and($this->results)->toBe([false]);

    // A place where no file is has nothing to back up, and takes the text.
    $this->questions->answers = [$this->texts->files->at('elsewhere.txt')];
    ($this->save)();
    expect(file_get_contents($this->texts->files->at('elsewhere.txt')))->toBe("xa\n")
        ->and($this->tab->isChanged())->toBeFalse()
        ->and($this->tab->content->notice)->toBeNull()
        ->and($this->results)->toBe([false, true]);
});

it('keeps none without the setting or the place for them, as before there were any', function () {
    $this->settings->rememberKeepsBackups(true);
    $this->saver = $this->texts->saver;
    $this->texts->type($this->tab, Side::LEFT, 'x');
    ($this->save)();

    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("xa\n")
        ->and(file_exists($this->folder))->toBeFalse();
});
