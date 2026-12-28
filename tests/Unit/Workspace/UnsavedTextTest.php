<?php

use App\Text\Side;
use App\Workspace\Tab;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts;
    $this->questions = $this->texts->questions;
    $this->went = 0;
    $this->settle = fn (Tab ...$tabs) => $this->texts->unsaved->settle($tabs, function (): void {
        $this->went++;
    });
});

afterEach(function () {
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('goes on at once when there is nothing to lose', function () {
    ($this->settle)($this->texts->workspace->active, $this->texts->open("a\n", "b\n"));

    expect($this->went)->toBe(1)->and($this->questions->asked)->toBe([]);
});

it('asks about each unsaved side, and saves only once all are answered', function () {
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->type($tab, Side::RIGHT, 'y');

    ($this->settle)($tab);
    expect($this->questions->questions[0]->message)->toBe('Save changes to “file.txt”?')
        ->and($this->questions->questions[0]->detail)->toContain('left file, in '.$this->texts->files->at('left'))
        ->and($this->questions->questions[0]->answers)->toBe(['Save', 'Cancel', 'Discard']);

    $this->questions->answer('Save');
    expect($this->texts->onDisk($tab, Side::LEFT))->toBe("a\n")
        ->and($this->questions->questions[1]->detail)->toContain('right file, in '.$this->texts->files->at('right'));

    $this->questions->answer('Discard');
    expect($this->went)->toBe(1)
        ->and($this->texts->onDisk($tab, Side::LEFT))->toBe("xa\n")
        ->and($this->texts->onDisk($tab, Side::RIGHT))->toBe("b\n");
});

it('leaves everything as it was after a Cancel, also after another answer', function () {
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->type($tab, Side::RIGHT, 'y');
    $other = $this->texts->workspace->newTab();

    $this->questions->answers = ['Save', 'Cancel'];
    ($this->settle)($tab);
    expect($this->went)->toBe(0)
        ->and($this->texts->onDisk($tab, Side::LEFT))->toBe("a\n")
        ->and($tab->content->editing->unsavedSides())->toBe(Side::cases())
        ->and($this->texts->workspace->active)->toBe($other);
});

it('does not go on when a side could not be saved', function () {
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    $this->texts->writeElsewhere($tab, Side::LEFT, "theirs\n");

    $this->questions->answers = ['Save', 'Cancel'];
    ($this->settle)($tab);
    expect($this->went)->toBe(0)
        ->and($this->questions->asked)->toBe(['Save changes to “file.txt”?', 'Replace “file.txt”?'])
        ->and($tab->isChanged())->toBeTrue();
});

it('brings each tab to the front as it asks about it', function () {
    $first = $this->texts->open("a\n", "b\n", 'first.txt');
    $second = $this->texts->open("a\n", "b\n", 'second.txt');
    $this->texts->type($first, Side::LEFT, 'x');
    $this->texts->type($second, Side::RIGHT, 'y');
    $this->texts->workspace->newTab();

    ($this->settle)(...$this->texts->workspace->tabs);
    expect($this->texts->workspace->active)->toBe($first);

    $this->questions->answer('Discard');
    expect($this->texts->workspace->active)->toBe($second)->and($this->went)->toBe(0);

    $this->questions->answer('Save');
    expect($this->went)->toBe(1)->and($this->texts->onDisk($second, Side::RIGHT))->toBe("yb\n");
});

it('asks nothing while the user is being asked already', function () {
    $tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($tab, Side::LEFT, 'x');
    ($this->settle)($tab);
    ($this->settle)($tab);

    expect($this->questions->asked)->toHaveCount(1);
});
