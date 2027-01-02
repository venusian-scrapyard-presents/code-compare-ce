<?php

use App\Sessions\Session;
use App\Text\Recovery\RecordStore;
use App\Text\Side;
use App\Workspace\RecordKeeper;
use App\Workspace\TextWork;
use Tests\Fixtures\ClockedLoop;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts(ClockedLoop::make());
    $this->folder = $this->texts->files->at('recovery');
    $this->keep = fn (float $every = 0.0, int $longest = 1_000_000): RecordKeeper => $this->keeper = new RecordKeeper(
        $this->texts->workspace, $this->texts->loop, $this->store = new RecordStore($this->folder), $every, $longest,
    );

    // The records there are, as the texts in them by the name of the file: "1-left.unsaved" and so on.
    $this->kept = function (): array {
        $kept = [];

        foreach (glob("{$this->folder}/*/*.unsaved") as $file) {
            $kept[basename($file, '.unsaved')] = explode("\n", file_get_contents($file), 3)[2];
        }

        return $kept;
    };
});

afterEach(function () {
    $this->store = $this->keeper = null;
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('writes down the text of each unsaved side, and the files stay as they are', function () {
    ($this->keep)();
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->loop->turns();
    expect(file_exists($this->folder))->toBeFalse();

    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();
    expect(($this->kept)())->toBe(['1-left' => "xa\n"]);

    $this->texts->type($tab, Side::RIGHT, 'y');
    $this->texts->loop->turns();
    expect(($this->kept)())->toBe(['1-left' => "xa\n", '1-right' => "yb\n"])
        ->and($this->texts->onDisk($tab, Side::LEFT))->toBe("a\n");
});

it('writes down no text that is too long for it, and says so once', function () {
    ($this->keep)(longest: 10);
    $tab = $this->texts->open("a long text\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();

    expect(($this->kept)())->toBe([])->and($tab->content->notice)->toContain('too long');

    $tab->content->notify(null);
    $this->texts->type($tab, Side::LEFT, 'y');
    $this->texts->loop->turns(6);
    expect($tab->content->notice)->toBeNull();
});

it('waits between two writes, however much is typed', function () {
    ($this->keep)(3600.0);
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, '1');
    $this->texts->loop->advance(3599.0);
    expect(($this->kept)())->toBe([]);

    $this->texts->loop->advance(1.0);
    expect(($this->kept)())->toBe(['1-left' => "1a\n"]);

    $this->texts->type($tab, Side::LEFT, '2');
    $this->texts->type($tab, Side::LEFT, '3');
    $this->texts->loop->turns(6);
    expect(($this->kept)())->toBe(['1-left' => "1a\n"]);

    $this->texts->loop->advance(3600.0);
    expect(($this->kept)())->toBe(['1-left' => "321a\n"]);
});

it('writes nothing again while the text is the same', function () {
    ($this->keep)();
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();
    $file = glob("{$this->folder}/*/*.unsaved")[0];
    file_put_contents($file, 'as it was');
    $this->texts->workspace->touch($tab);
    $this->texts->loop->turns(6);

    expect(file_get_contents($file))->toBe('as it was');
});

it('forgets a side that is saved, undone or read again', function (Closure $settle) {
    ($this->keep)();
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::RIGHT, 'y');
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();
    $settle($this->texts, $tab);
    $this->texts->workspace->touch($tab);
    $this->texts->loop->turns(6);

    expect(($this->kept)())->toBe(['1-right' => "yb\n"]);
})->with([
    'saved' => [fn (OpenTexts $texts, $tab) => $texts->saver->save($tab, Side::LEFT)],
    'undone' => [fn (OpenTexts $texts, $tab) => $tab->content->editing->undo()],
    'read again' => [fn (OpenTexts $texts, $tab) => $tab->content->ask(TextWork::RELOAD_LEFT)],
]);

it('writes a side down again that is edited after it was saved', function () {
    ($this->keep)();
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();
    $this->texts->saver->save($tab, Side::LEFT);
    $this->texts->type($tab, Side::LEFT, 'y');
    $this->texts->loop->turns();

    expect(($this->kept)())->toBe(['1-left' => "yxa\n"]);
});

it('forgets a tab that closes, goes home or shows other files', function (Closure $leave) {
    ($this->keep)();
    $other = $this->texts->open("a\n", "b\n", 'other.txt');
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($other, Side::LEFT, 'stays ');
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();
    expect(($this->kept)())->toHaveCount(2);

    $leave($this->texts->workspace, $tab);
    $this->texts->loop->turns(6);
    expect(array_values(($this->kept)()))->toBe(["stays a\n"]);
})->with([
    'closes' => [fn ($workspace, $tab) => $workspace->close($tab)],
    'goes home' => [fn ($workspace, $tab) => $workspace->home()],
    'other files' => [fn ($workspace, $tab) => $workspace->changeSession($tab, Session::text('/c', '/d'))],
]);

it('writes what is still unsaved when the app is told to stop, without waiting', function () {
    ($this->keep)(60.0);
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->keeper->stop();

    expect(($this->kept)())->toBe(['1-left' => "xa\n"])
        ->and(new RecordStore($this->folder)->abandoned()->comparisons)->toHaveCount(1);
});

it('keeps nothing of a side whose text the user discards as the app ends', function () {
    ($this->keep)();
    $this->texts->unsaved->onDiscard($this->keeper->discarded(...));
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->type($tab, Side::RIGHT, 'y');
    $this->texts->loop->turns();

    $this->texts->questions->answers = ['Discard', 'Save'];
    $this->texts->unsaved->settle([$tab], fn () => $this->keeper->stop());

    expect(($this->kept)())->toBe([])
        ->and(glob("{$this->folder}/*"))->toBe([]);
});

it('keeps the text while the user has not answered to the end, or cancels', function () {
    ($this->keep)();
    $this->texts->unsaved->onDiscard($this->keeper->discarded(...));
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->type($tab, Side::RIGHT, 'y');
    $this->texts->loop->turns();
    $this->texts->questions->answers = ['Discard', 'Cancel'];
    $this->texts->unsaved->settle([$tab], fn () => null);

    expect(($this->kept)())->toBe(['1-left' => "xa\n", '1-right' => "yb\n"]);
});

it('keeps a text again that is edited after it was discarded', function () {
    ($this->keep)();
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();
    $this->keeper->discarded($tab, Side::LEFT);
    $this->texts->workspace->touch($tab);
    $this->texts->loop->turns();
    expect(($this->kept)())->toBe([]);

    $this->texts->type($tab, Side::LEFT, 'y');
    $this->texts->loop->turns();
    expect(($this->kept)())->toBe(['1-left' => "yxa\n"]);
});

it('says once that a text cannot be kept, and goes on trying', function () {
    $this->texts->files->write('in the way', 'recovery');
    ($this->keep)();
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->loop->turns();
    expect($tab->content->notice)->toContain('cannot be kept');

    $tab->content->notify(null);
    $this->texts->type($tab, Side::LEFT, 'y');
    $this->texts->loop->turns();
    expect($tab->content->notice)->toBeNull();

    unlink($this->folder);
    $this->texts->loop->until(fn () => ($this->kept)() !== []);
    expect(($this->kept)())->toBe(['1-left' => "yxa\n"]);
});

it('keeps the text of a file that is gone from disk, whether or not it was edited', function () {
    ($this->keep)();
    $tab = $this->texts->open("a\n", "b\n");
    unlink($tab->content->path(Side::LEFT));
    $tab->content->editing->checkFile(Side::LEFT);
    $this->texts->workspace->touch($tab);
    $this->texts->loop->turns();

    expect(($this->kept)())->toBe(['1-left' => "a\n"]);
});

it('ends all the same when the text cannot be written down any more, and only once', function () {
    ($this->keep)(3600.0);
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    file_put_contents($this->folder, 'a file where the folder would be');
    $this->keeper->stop();
    unlink($this->folder);
    $this->keeper->stop();

    expect(file_exists($this->folder))->toBeFalse();
});

it('writes down at the end what was still to be written', function () {
    ($this->keep)(3600.0);
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    expect(($this->kept)())->toBe([]);

    $this->keeper->stop();
    expect(($this->kept)())->toBe(['1-left' => "xa\n"]);
});
