<?php

use App\Commands\AppCommands;
use App\Commands\Registry;
use App\Commands\TabCommands;
use App\Folders\ContentResult;
use App\Folders\Contents\Method;
use App\Gigs\CompareContents;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Text\Side;
use App\Workspace\ContentAnswer;
use App\Workspace\ContentCompare;
use App\Workspace\Home;
use App\Workspace\Leaving;
use App\Workspace\Tab;
use Tests\Fixtures\AnsweredContentQuestion;
use Tests\Fixtures\HeldPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts;
    $this->workspace = $this->texts->workspace;
    $this->questions = $this->texts->questions;
    $this->leaving = new Leaving($this->workspace, $this->questions, $this->texts->unsaved);
    $this->pool = new HeldPool($this->texts->loop);
    $this->contents = new ContentCompare($this->workspace, new AppSettings, new AnsweredContentQuestion, $this->pool, $this->texts->loop, fn (mixed ...$pair) => new CompareContents(...$pair), batchEvery: 0.0);

    // A folder comparison whose pairs a, b and c are being compared until the test settles them.
    $this->compare = function (string $name = 'src'): Tab {
        $folder = ['a' => '1', 'b' => '1', 'c' => '1'];
        $tab = $this->workspace->start(Session::folders("/old/{$name}", "/new/{$name}"));
        $tab->content->load(new MemoryFolders($folder, $folder)->readTree());
        $tab->content->selection->selectAll();
        $this->contents->start($tab, new ContentAnswer(Method::BINARY));
        $this->texts->loop->turns();

        return $tab;
    };
    $this->went = 0;
    $this->leave = fn (Tab ...$tabs) => $this->leaving->settle($tabs, function (): void {
        $this->went++;
    });
});

afterEach(function () {
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('goes on at once when nothing is being compared and nothing is unsaved', function () {
    $tab = ($this->compare)();

    foreach (['a', 'b', 'c'] as $name) {
        $this->pool->settle($name, ContentResult::BINARY_SAME);
        $this->texts->loop->turns();
    }

    expect($this->leaving->hasToAsk([$tab]))->toBeFalse();
    ($this->leave)($tab, $this->texts->open("a\n", "b\n"));
    expect($this->went)->toBe(1)->and($this->questions->asked)->toBe([]);
});

it('asks before it stops a comparison of contents, and says how much is left', function () {
    $tab = ($this->compare)();
    $this->pool->settle('a', ContentResult::BINARY_SAME);
    $this->texts->loop->turns();
    $this->workspace->newTab();
    expect($this->leaving->hasToAsk([$tab]))->toBeTrue();

    ($this->leave)($tab);
    expect($this->questions->asked)->toBe(['Stop comparing contents?'])
        ->and($this->questions->questions[0]->detail)->toContain('“src”')->toContain('2 pairs')
        ->and($this->questions->questions[0]->answers)->toBe(['Stop', 'Cancel'])
        ->and($this->workspace->active)->toBe($tab)
        ->and($this->went)->toBe(0)
        ->and($tab->content->comparesContents())->toBeTrue();

    $this->questions->answer('Stop');
    expect($this->went)->toBe(1);
});

it('lets the comparison go on after a Cancel, and goes back to the tab that was in front', function () {
    $tab = ($this->compare)();
    $other = $this->workspace->newTab();
    $this->questions->answers = ['Cancel'];
    ($this->leave)($tab);

    expect($this->went)->toBe(0)
        ->and($tab->content->comparesContents())->toBeTrue()
        ->and($this->workspace->active)->toBe($other);
});

it('asks about each tab that compares contents, and then about unsaved text', function () {
    [$first, $second] = [($this->compare)('one'), ($this->compare)('two')];
    $text = $this->texts->open("a\n", "b\n");
    $this->texts->type($text, Side::LEFT, 'x');
    $this->questions->answers = ['Stop', 'Stop', 'Discard'];
    ($this->leave)($text, $first, $second);

    expect($this->questions->asked)->toBe(['Stop comparing contents?', 'Stop comparing contents?', 'Save changes to “file.txt”?'])
        ->and($this->went)->toBe(1);
});

it('saves nothing when the comparison is to go on', function () {
    $tab = ($this->compare)();
    $text = $this->texts->open("a\n", "b\n");
    $this->texts->type($text, Side::LEFT, 'x');
    $this->questions->answers = ['Cancel'];
    ($this->leave)($text, $tab);

    expect($this->questions->asked)->toHaveCount(1)
        ->and($this->texts->onDisk($text, Side::LEFT))->toBe("a\n")
        ->and($this->went)->toBe(0);
});

it('is what closing a tab, going home and quitting ask through', function (string $command) {
    $registry = new Registry($this->workspace)->add(...TabCommands::all($this->leaving), ...AppCommands::all($this->leaving, function (): void {
        $this->went++;
    }));
    $tab = ($this->compare)();
    $left = fn (): bool => $this->went === 1 || $tab->content instanceof Home || is_null($this->workspace->tab($tab->id));

    $this->questions->answers = ['Cancel'];
    $registry->run($command);
    expect($left())->toBeFalse()->and($tab->content->comparesContents())->toBeTrue();

    $this->questions->answers = ['Stop'];
    $registry->run($command);
    expect($left())->toBeTrue();
})->with(['tabs.close', 'tabs.home', 'app.quit']);

it('asks nothing while the user is being asked already', function () {
    $tab = ($this->compare)();
    ($this->leave)($tab);
    ($this->leave)($tab);

    expect($this->questions->asked)->toHaveCount(1);
});
