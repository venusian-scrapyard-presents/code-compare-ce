<?php

use App\Commands\AppCommands;
use App\Commands\Registry;
use App\Commands\TabCommands;
use App\Commands\TextFileCommands;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use App\Text\Encoding;
use App\Text\Side;
use App\Workspace\TabKind;
use App\Workspace\TextWork;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts;
    $this->questions = $this->texts->questions;
    $this->quits = 0;
    $this->commands = new Registry($this->texts->workspace)->add(
        ...new TextFileCommands($this->texts->saver, $this->texts->unsaved, $this->questions)->all(),
        ...TabCommands::all($this->texts->leaving),
        ...AppCommands::all($this->texts->leaving, function (): void {
            $this->quits++;
        }),
    );
    $this->tab = $this->texts->open("a\n", "b\n");
});

afterEach(function () {
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('has its keys', function () {
    $keys = array_column($this->commands->all(), 'shortcut', 'id');

    expect([$keys['text.save'], $keys['text.save-as'], $keys['text.reload'], $keys['text.recompare'], $keys['app.quit']])
        ->toBe(['Primary+S', 'Primary+Shift+S', 'Primary+R', 'Primary+Shift+R', 'Primary+Q']);
});

it('saves the side of the caret, when it has something to save', function () {
    expect($this->commands->isEnabled('text.save'))->toBeFalse()->and($this->commands->isEnabled('text.save-as'))->toBeTrue();
    $this->texts->type($this->tab, Side::RIGHT, 'x');
    expect($this->commands->isEnabled('text.save'))->toBeFalse();

    $this->tab->content->selection->place(Side::RIGHT, 0);
    expect($this->commands->run('text.save'))->toBeTrue()
        ->and($this->texts->onDisk($this->tab, Side::RIGHT))->toBe("xb\n");

    $this->questions->answers = [$this->texts->files->at('new.txt')];
    $this->commands->run('text.save-as');
    expect(file_get_contents($this->texts->files->at('new.txt')))->toBe("xb\n");
});

it('asks about unsaved text before it reads the files again', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->questions->answers = ['Cancel'];
    $this->commands->run('text.reload');
    $this->texts->loop->turns(4);
    expect($this->tab->content->editing->comparison->left->toBytes())->toBe("xa\n");

    $this->questions->answers = ['Discard'];
    $this->commands->run('text.reload');
    expect($this->commands->isEnabled('text.recompare'))->toBeFalse();
    $this->texts->loop->turns(4);
    expect($this->tab->content->editing->comparison->left->toBytes())->toBe("a\n")
        ->and($this->tab->isChanged())->toBeFalse();
});

it('asks before a recompare clears what can be undone, and keeps the edits', function () {
    $this->texts->type($this->tab, Side::LEFT, "b\n");
    $this->questions->answers = ['Cancel'];
    $this->commands->run('text.recompare');
    expect($this->tab->content->isBusy())->toBeFalse();

    $this->questions->answers = ['Recompare'];
    $this->commands->run('text.recompare');
    expect($this->tab->content->doing)->toBe(TextWork::RECOMPARE);

    $this->texts->loop->turns(4);
    expect($this->tab->content->editing->canUndo())->toBeFalse()
        ->and($this->tab->content->editing->comparison->left->toBytes())->toBe("b\na\n")
        ->and($this->tab->isChanged())->toBeTrue()
        ->and($this->questions->asked)->toHaveCount(2);

    $this->commands->run('text.recompare');
    expect($this->questions->asked)->toHaveCount(2);
});

it('exchanges the two files, each read and shown as it was', function () {
    $paths = [$this->tab->content->path(Side::LEFT), $this->tab->content->path(Side::RIGHT)];
    $text = $this->tab->content;
    $text->askToReadAs(Side::LEFT, Encoding::WINDOWS_1252);
    $this->texts->workspace->touch($this->tab);
    expect($this->commands->isEnabled('text.swap'))->toBeFalse();
    $this->texts->loop->turns(4);

    $text->show($text->display->with(fullEdit: ! $text->display->fullEdit));
    $text->share = 300;
    $text->binariesAllowed = ['RIGHT' => true];
    $this->commands->run('text.swap');
    $this->texts->loop->turns(4);
    $swapped = $this->tab->content;

    expect([$swapped->path(Side::LEFT), $swapped->path(Side::RIGHT)])->toBe([$paths[1], $paths[0]])
        ->and($swapped->editing->comparison->left->toBytes())->toBe("b\n")
        ->and($swapped->editing->comparison->right->toBytes())->toBe("a\n")
        ->and($swapped->editing->file(Side::LEFT)->chosen)->toBeNull()
        ->and($swapped->editing->file(Side::RIGHT)->chosen)->toBe(Encoding::WINDOWS_1252)
        ->and($swapped->display)->toBe($text->display)
        ->and($swapped->share)->toBe(300)
        ->and($swapped->binariesAllowed)->toBe(['LEFT' => true])
        ->and($this->questions->asked)->toBe([])
        ->and(new Sessions()->recent(SessionKind::TEXT)[0]->left)->toBe($paths[1]);

    $this->commands->run('text.swap');
    $this->texts->loop->turns(4);
    expect($this->tab->content->path(Side::LEFT))->toBe($paths[0])
        ->and($this->tab->content->editing->file(Side::LEFT)->chosen)->toBe(Encoding::WINDOWS_1252);
});

it('asks about unsaved text before it exchanges the files', function (string $answer, string $left, string $right) {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->questions->answers = [$answer];
    $this->commands->run('text.swap');
    $this->texts->loop->turns(4);
    $comparison = $this->tab->content->editing->comparison;

    expect($this->questions->asked)->toHaveCount(1)
        ->and([$comparison->left->toBytes(), $comparison->right->toBytes()])->toBe([$left, $right]);
})->with([
    ['Cancel', "xa\n", "b\n"],
    ['Save', "b\n", "xa\n"],
    ['Discard', "b\n", "a\n"],
]);

it('has nothing to exchange when both sides are the same file', function () {
    $path = $this->tab->content->path(Side::LEFT);
    $this->texts->read($this->texts->workspace->start(Session::text($path, $path)));

    expect($this->commands->isEnabled('text.swap'))->toBeFalse()
        ->and($this->commands->isEnabled('text.reload'))->toBeTrue();
});

it('asks before a tab with unsaved text is closed or goes home', function (string $command) {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->questions->answers = ['Cancel'];
    $this->commands->run($command);
    expect($this->tab->kind())->toBe(TabKind::TEXT)->and($this->texts->workspace->tab($this->tab->id))->toBe($this->tab);

    $this->questions->answers = ['Save'];
    $this->commands->run($command);
    expect($this->texts->workspace->active->kind())->toBe(TabKind::HOME)
        ->and(file_get_contents($this->texts->files->at('left/file.txt')))->toBe("xa\n");
})->with(['tabs.close', 'tabs.home']);

it('discards the text of a tab that is closed so', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $other = $this->texts->workspace->newTab();
    $this->questions->answers = ['Discard'];
    $this->commands->run('tabs.close', $this->tab);

    expect($this->texts->workspace->tabs)->toBe([$other])
        ->and(file_get_contents($this->texts->files->at('left/file.txt')))->toBe("a\n");
});

it('asks before the app quits', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->workspace->newTab();
    $this->questions->answers = ['Cancel', 'Discard'];
    $this->commands->run('app.quit');
    expect($this->quits)->toBe(0);

    $this->commands->run('app.quit');
    expect($this->quits)->toBe(1);
});
