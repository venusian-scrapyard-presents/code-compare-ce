<?php

use App\Text\Side;
use App\Workspace\Change;
use App\Workspace\Tab;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts;
    $this->questions = $this->texts->questions;
    $this->tab = $this->texts->open("a\nb\n", "a\nc\n");
    $this->text = $this->tab->content;
    $this->bytes = fn (Side $side) => $this->text->editing->comparison->document($side)->toBytes();
    $this->comeBack = function (): void {
        $home = $this->texts->workspace->newTab();
        $this->texts->workspace->activate($this->tab);
        $this->texts->loop->turns(8);
        $this->texts->workspace->close($home);
    };
});

afterEach(function () {
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('does nothing when the files are as they were, or were saved here', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->saver->save($this->tab, Side::LEFT);
    $editing = $this->text->editing;
    ($this->comeBack)();

    expect($this->questions->asked)->toBe([])
        ->and($editing->canUndo())->toBeTrue()
        ->and($this->text->notice)->toBeNull();
});

it('asks whether to read a changed file again, and leaves the other side its unsaved text', function () {
    $this->texts->type($this->tab, Side::RIGHT, 'mine ');
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "a\nnew\n");
    $this->questions->answers = ['Reload'];
    ($this->comeBack)();

    expect($this->questions->asked)->toBe(['“file.txt” has changed on disk. Read it again?'])
        ->and($this->questions->questions[0]->answers)->toBe(['Reload', 'Not Now'])
        ->and(($this->bytes)(Side::LEFT))->toBe("a\nnew\n")
        ->and(($this->bytes)(Side::RIGHT))->toBe("mine a\nc\n")
        ->and($this->text->editing->unsavedSides())->toBe([Side::RIGHT])
        ->and($this->text->notice)->toContain('has been read again')
        ->and(EditedPairs::fault($this->text->editing))->toBeNull();
});

it('leaves a changed file unread when the user says so, and asks again only when it changes again', function () {
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");
    $this->questions->answers = ['Not Now'];
    ($this->comeBack)();
    ($this->comeBack)();
    expect($this->questions->asked)->toHaveCount(1)
        ->and(($this->bytes)(Side::LEFT))->toBe("a\nb\n");

    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs again\n");
    $this->questions->answers = ['Reload'];
    ($this->comeBack)();
    expect($this->questions->asked)->toHaveCount(2)
        ->and(($this->bytes)(Side::LEFT))->toBe("theirs again\n");
});

it('changes nothing about a tab before everyone has heard that it is the active one', function () {
    $this->texts->workspace->newTab();
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "left\n");
    $this->questions->answers = ['Reload'];
    $heard = [];
    $this->texts->workspace->onChange(function (Change $change, Tab $tab) use (&$heard): void {
        $heard[] = $change;
    });
    $this->texts->workspace->activate($this->tab);
    expect($heard)->toBe([Change::ACTIVATED])
        ->and($this->questions->asked)->toBe([]);

    $this->texts->loop->turns(4);
    expect(($this->bytes)(Side::LEFT))->toBe("left\n");
});

it('asks about both at once, and reads again the left, the right or both', function (string $answer, string $left, string $right) {
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "left\n");
    $this->texts->writeElsewhere($this->tab, Side::RIGHT, "right\n");
    $this->questions->answers = [$answer];
    ($this->comeBack)();

    expect($this->questions->asked)->toBe(['Both files have changed on disk. Read them again?'])
        ->and($this->questions->questions[0]->answers)->toBe(['Reload Both', 'Reload Left', 'Reload Right', 'Not Now'])
        ->and(($this->bytes)(Side::LEFT))->toBe($left)
        ->and(($this->bytes)(Side::RIGHT))->toBe($right)
        ->and($this->text->isBusy())->toBeFalse();

    // What was not read again is not asked about a second time.
    ($this->comeBack)();
    expect($this->questions->asked)->toHaveCount(1);
})->with([
    'both' => ['Reload Both', "left\n", "right\n"],
    'left' => ['Reload Left', "left\n", "a\nc\n"],
    'right' => ['Reload Right', "a\nb\n", "right\n"],
    'neither' => ['Not Now', "a\nb\n", "a\nc\n"],
]);

it('has Return keep unsaved text, says what would be lost, and asks once for each change', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");

    $this->questions->answers = ['Keep Mine'];
    ($this->comeBack)();
    ($this->comeBack)();
    expect($this->questions->asked)->toBe(['“file.txt” has changed on disk. Read it again?'])
        ->and($this->questions->questions[0]->answers)->toBe(['Keep Mine', 'Reload'])
        ->and($this->questions->questions[0]->detail)->toContain('Reading the left side again loses what was changed here and not saved.')
        ->and(($this->bytes)(Side::LEFT))->toBe("xa\nb\n");

    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs again\n");
    $this->questions->answers = ['Reload'];
    ($this->comeBack)();
    expect($this->questions->asked)->toHaveCount(2)
        ->and(($this->bytes)(Side::LEFT))->toBe("theirs again\n")
        ->and($this->tab->isChanged())->toBeFalse();
});

it('offers every choice with Keep Mine first when both changed and one side has unsaved text', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");
    $this->texts->writeElsewhere($this->tab, Side::RIGHT, "right\n");
    ($this->comeBack)();
    expect($this->questions->questions[0]->answers)->toBe(['Keep Mine', 'Reload Both', 'Reload Left', 'Reload Right'])
        ->and(($this->bytes)(Side::RIGHT))->toBe("a\nc\n");

    $this->questions->answer('Reload Right');
    $this->texts->loop->turns(4);
    expect(($this->bytes)(Side::RIGHT))->toBe("right\n")
        ->and(($this->bytes)(Side::LEFT))->toBe("xa\nb\n");
});

it('keeps the text of a file that is gone, and says so once', function () {
    unlink($this->text->path(Side::RIGHT));
    ($this->comeBack)();
    expect($this->text->notice)->toContain('no longer on disk')
        ->and($this->tab->isChanged())->toBeTrue()
        ->and(($this->bytes)(Side::RIGHT))->toBe("a\nc\n");

    $this->text->notify(null);
    ($this->comeBack)();
    expect($this->text->notice)->toBeNull();

    $this->texts->saver->save($this->tab, Side::RIGHT);
    expect($this->texts->onDisk($this->tab, Side::RIGHT))->toBe("a\nc\n")->and($this->tab->isChanged())->toBeFalse();
});
