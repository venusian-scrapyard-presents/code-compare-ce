<?php

use App\Commands\BarButton;
use App\Commands\Registry;
use App\Commands\Toolbar;
use App\Folders\Side;
use App\Sessions\Session;
use App\Workspace\Questions;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->questions = new AnsweredQuestions;
    $this->app = StoredApp::boot(fn (object $app) => $app->registerSingleton(Questions::class, fn () => $this->questions));
    $this->workspace = $this->app->make(Workspace::class);
    $this->commands = $this->app->make(Registry::class);
    $this->bar = new Toolbar($this->commands);

    $this->openFolders = function (): void {
        $this->tab = $this->workspace->start(Session::folders('/left', '/right'));
        $this->tab->content->load(new MemoryFolders(['a' => ['x' => '1'], 'b' => '1'], ['a' => ['x' => '1'], 'b' => '2'])->readTree());
    };
    $this->openText = function (): void {
        $this->tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
        $this->tab->content->load(EditedPairs::aligned(['a|a', 'b|c']));
    };
    $this->buttons = fn (): array => array_merge(
        ...$this->bar->sections($this->tab->content->kind()),
        ...[$this->bar->trailing($this->tab->content->kind())],
    );
    $this->button = fn (string $label): BarButton => array_find(($this->buttons)(), fn (BarButton $button) => $button->label === $label)
        ?? throw new RuntimeException("There is no button {$label}.");
    $this->labels = fn (TabKind $kind): array => array_map(fn (array $section) => array_column($section, 'label'), $this->bar->sections($kind));
    $this->pressed = fn (): array => array_column(array_filter(($this->buttons)(), fn (BarButton $button) => $button->isPressed), 'label');
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    StoredApp::end($this);
});

it('has the folder view’s buttons in their order, with lines between the sections', function () {
    ($this->openFolders)();

    expect(($this->labels)(TabKind::FOLDERS))->toBe([
        ['Home', 'Sessions'],
        ['All', 'Diffs', 'Same'],
        ['Structure'],
        ['Minor', 'Rules', 'Copy', 'Expand', 'Collapse', 'Select', 'Files', 'Refresh', 'Swap', 'Stop'],
    ])->and(array_column($this->bar->trailing(TabKind::FOLDERS), 'label'))->toBe(['Filters', 'Peek'])
        ->and(array_column(array_filter(($this->buttons)(), fn (BarButton $button) => $button->hasArrow), 'label'))->toBe(['Sessions', 'Diffs', 'Structure']);
});

it('has the text view’s buttons in their order', function () {
    ($this->openText)();

    expect(($this->labels)(TabKind::TEXT))->toBe([
        ['Home', 'Sessions'],
        ['All', 'Diffs', 'Same', 'Context', 'Minor'],
        ['Rules', 'Format', 'Copy', 'Edit'],
        ['Next Section', 'Prev Section', 'Swap', 'Reload'],
    ])->and($this->bar->trailing(TabKind::TEXT))->toBe([])
        ->and(array_column(array_filter(($this->buttons)(), fn (BarButton $button) => $button->hasArrow), 'label'))->toBe(['Sessions', 'Format']);
});

it('has no bar on home', function () {
    expect($this->bar->sections(TabKind::HOME))->toBe([])
        ->and($this->bar->trailing(TabKind::HOME))->toBe([]);
});

it('makes every button of a command, disabled exactly when the command is, with a symbol and a hint', function (string $open) {
    ($this->{$open})();

    $look = function (): void {
        foreach (($this->buttons)() as $button) {
            foreach ([$button->id, ...array_merge(...$button->menu)] as $id) {
                expect($this->commands->has($id))->toBeTrue("There is no command {$id}.");
            }

            expect($button->hint)->not->toBe('')
                ->and(config('toolkits.appkit.symbols'))->toHaveKey($button->symbol)
                ->and($button->isEnabled)->toBe($button->opensMenu
                    ? array_any(array_merge(...$button->menu), fn (string $id) => $this->commands->isEnabled($id))
                    : $this->commands->isEnabled($button->id));
        }
    };

    $look();
    $this->commands->run($open === 'openFolders' ? 'folders.select-all' : 'text.select-all');
    $look();
})->with(['openFolders', 'openText']);

it('has the display filter that is on pressed, and never two', function (string $open, string $kind) {
    ($this->{$open})();
    $of = fn () => array_values(array_intersect(['All', 'Diffs', 'Same'], ($this->pressed)()));
    expect($of())->toBe(['All']);

    foreach (['show-differences' => 'Diffs', 'show-same' => 'Same', 'show-all' => 'All'] as $command => $label) {
        $this->commands->run("{$kind}.{$command}");
        expect($of())->toBe([$label]);
    }
})->with([['openFolders', 'folders'], ['openText', 'text']]);

it('has Minor, Context and Edit pressed while they are on', function () {
    ($this->openText)();
    $wasPressed = ($this->button)('Edit')->isPressed;
    $this->commands->run('text.show-context');
    $this->commands->run('text.full-edit');
    $this->commands->run('text.ignore-unimportant');

    expect(($this->button)('Context')->isPressed)->toBeTrue()
        ->and(($this->button)('Minor')->isPressed)->toBeTrue()
        ->and(($this->button)('Edit')->isPressed)->toBe(! $wasPressed);
});

it('opens a menu of four ways to show folders, and is called after the one that is on', function () {
    ($this->openFolders)();
    $structure = ($this->button)('Structure');
    $titles = fn (array $ids) => array_map(fn (string $id) => $this->commands->get($id)->title, $ids);

    expect($structure->opensMenu)->toBeTrue()
        ->and($structure->isPressed)->toBeTrue()
        ->and($structure->menu)->toHaveCount(1)
        ->and($titles($structure->menu[0]))->toBe([
            'Always Show Folders', 'Compare Files and Folder Structure', 'Only Compare Files', 'Ignore Folder Structure',
        ])
        ->and(array_values(array_filter($structure->menu[0], $this->commands->isChecked(...))))->toBe(['folders.compare-structure']);

    foreach (['folders.only-files' => 'Files', 'folders.always-show-folders' => 'All', 'folders.compare-structure' => 'Structure'] as $id => $label) {
        $this->commands->run($id);
        $button = $this->bar->sections(TabKind::FOLDERS)[2][0];
        expect($button->label)->toBe($label)
            ->and($button->key)->toBe('structure')
            ->and(array_values(array_filter($button->menu[0], $this->commands->isChecked(...))))->toBe([$id]);
    }
});

it('offers under Diffs what else can be shown, and checks what is', function () {
    ($this->openFolders)();
    $this->commands->run('folders.show-differences');
    $diffs = ($this->button)('Diffs');
    $ids = array_merge(...$diffs->menu);

    expect($diffs->opensMenu)->toBeFalse()
        ->and($diffs->id)->toBe('folders.show-differences')
        ->and($ids)->toHaveCount(10)
        ->and(array_values(array_filter($ids, $this->commands->isChecked(...))))->toBe(['folders.show-differences']);

    // The bar shows that rows are hidden, whichever of them hides some.
    foreach ($ids as $id) {
        $this->commands->run($id);
        expect(($this->button)('Diffs')->isPressed)->toBeTrue()
            ->and(array_values(array_filter($ids, $this->commands->isChecked(...))))->toBe([$id]);
    }

    $this->commands->run('folders.show-all');
    expect(($this->button)('Diffs')->isPressed)->toBeFalse()
        ->and($this->questions->asked)->toBe([]);
});

it('copies away from the side that is selected, and asks which way when both are', function () {
    ($this->openFolders)();
    $selection = $this->tab->content->selection;
    $row = MemoryFolders::row($this->tab->content->tree, 'b');
    expect(($this->button)('Copy')->isEnabled)->toBeFalse();

    $selection->select($row, Side::LEFT);
    expect(($this->button)('Copy'))->toMatchObject(['id' => 'folders.copy-right', 'symbol' => 'copy-right', 'isEnabled' => true, 'opensMenu' => false]);

    $selection->select($row, Side::RIGHT);
    expect(($this->button)('Copy'))->toMatchObject(['id' => 'folders.copy-left', 'symbol' => 'copy-left', 'isEnabled' => true, 'opensMenu' => false]);

    $selection->select($row);
    expect(($this->button)('Copy'))->toMatchObject(['menu' => [['folders.copy-left', 'folders.copy-right']], 'isEnabled' => true, 'opensMenu' => true]);
});

it('says once that a button is not available yet when nothing is behind it', function (string $open, string $label) {
    ($this->{$open})();
    $button = ($this->button)($label);
    expect($button->isEnabled)->toBeTrue()
        ->and($button->isPressed)->toBeFalse();

    $before = $this->tab->content->session;
    $this->commands->run($button->id);

    expect($this->questions->asked)->toBe(["{$label} is not available yet."])
        ->and($this->questions->questions[0]->answers)->toBe(['OK'])
        ->and($this->tab->content->session)->toBe($before);
})->with([
    ['openFolders', 'Sessions'], ['openFolders', 'Rules'], ['openFolders', 'Filters'], ['openFolders', 'Peek'],
    ['openText', 'Sessions'], ['openText', 'Format'],
]);

it('says it of a choice in a menu too, by its name there', function (string $id, string $title) {
    ($this->openFolders)();
    $this->commands->run($id);

    expect($this->questions->asked)->toBe(["{$title} is not available yet."])
        ->and($this->commands->isChecked($id))->toBeFalse();
})->with([
    ['folders.ignore-structure', 'Ignore Folder Structure'],
]);

it('works from every button that is not one of those', function () {
    ($this->openFolders)();
    $this->commands->run(($this->button)('Expand')->id);
    expect($this->tab->content->tree->visibleCount())->toBe(3);

    $this->commands->run(($this->button)('Files')->id);
    expect($this->tab->content->selection->rows())->toHaveCount(2);

    $this->commands->run(($this->button)('Collapse')->id);
    $this->commands->run(($this->button)('Home')->id);

    expect($this->workspace->active->kind())->toBe(TabKind::HOME)
        ->and($this->questions->asked)->toBe([]);
});
