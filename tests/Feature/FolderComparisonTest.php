<?php

use App\Commands\Command;
use App\Commands\Registry;
use App\Folders\DisplayFilter;
use App\Folders\ReadError;
use App\Folders\Side;
use App\Folders\Status;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\FolderReader;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemToggled;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\Toggle;
use Tests\Fixtures\FolderFixture;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);
    $this->registry = $this->app->make(Registry::class);
    $this->bar = fn (): MenuBar => $this->app['config']['ui-toolkits.menus.default'];
    $this->load = function (): object {
        $tab = $this->workspace->start(Session::folders('/left', '/right'));
        $tab->content->load(new MemoryFolders(['a' => ['x' => '1'], 'b' => '1'], ['a' => ['x' => '1'], 'b' => '2'])->readTree());
        $this->workspace->touch($tab);

        return $tab;
    };
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    StoredApp::end($this);
});

it('puts the folder commands in the menus while a folder comparison is active', function () {
    ($this->load)();
    $bar = ($this->bar)();

    expect(array_map(fn (Menu $menu) => $menu->title, $bar->menus()))->toBe(['', 'File', 'Edit', 'View', 'Actions', 'Window']);

    foreach ($this->registry->all() as $command) {
        $item = $bar->findById($command->id);

        // One without a menu of its own is only on the toolbar.
        if (! in_array($command->tab, [null, TabKind::FOLDERS], true) || (is_null($command->group) && is_null($command->replaces))) {
            expect($item)->toBeNull();

            continue;
        }

        expect($item)->toBeInstanceOf(is_null($command->checked) ? Item::class : Toggle::class)
            ->and($item->label)->toBe($command->title)
            ->and($item->shortcut?->toSpec())->toBe($command->shortcut)
            ->and($item->enabled)->toBe($this->registry->isEnabled($command->id));
    }

    $this->workspace->home();
    expect(($this->bar)()->findById('folders.refresh'))->toBeNull();
});

it('gives every command a key of its own among those that are in the menus together', function (TabKind $kind) {
    $together = array_filter($this->registry->all(), fn (Command $command) => in_array($command->tab, [null, $kind], true));
    $shortcuts = array_filter(array_column($together, 'shortcut'));

    expect($shortcuts)->toBe(array_unique($shortcuts));
})->with(TabKind::cases());

it('draws a line above each section of a menu, and never as its first item', function () {
    ($this->load)();
    $view = array_find(($this->bar)()->menus(), fn (Menu $menu) => $menu->title === 'View');
    $lines = array_keys(array_filter($view->items, fn (object $item) => $item instanceof Separator));

    expect($lines)->toHaveCount(4)
        ->and($lines[0])->toBe(3)
        ->and($view->items[4]->id)->toBe('folders.ignore-unimportant')
        ->and($view->items[6]->id)->toBe('folders.always-show-folders');
});

it('checks the filter that is on, also when the one that is on is chosen again', function () {
    ($this->load)();
    $checked = fn () => array_values(array_filter(
        ['folders.show-all', 'folders.show-differences', 'folders.show-same'],
        fn (string $id) => ($this->bar)()->findById($id)->checked,
    ));
    $signals = $this->app['signals'];
    expect($checked())->toBe(['folders.show-all']);

    $signals->dispatch(new MenuItemToggled('main', 'folders.show-differences', true));
    expect($checked())->toBe(['folders.show-differences'])
        ->and($this->workspace->active->content->tree->filters->display)->toBe(DisplayFilter::DIFFERENCES);

    $signals->dispatch(new MenuItemToggled('main', 'folders.show-differences', false));
    expect($checked())->toBe(['folders.show-differences']);
});

it('works on the comparison through the menus, from selecting to opening a file', function () {
    $tab = ($this->load)();
    $click = fn (string $id) => $this->app['signals']->dispatch(new MenuItemClicked('main', $id));

    $click('folders.expand-all');
    $click('folders.select-all');
    expect($tab->content->selection->rows())->toHaveCount(3);

    $tab->content->selection->clear();
    $click('folders.next-difference');
    $click('folders.open-row');

    expect($this->workspace->active->kind())->toBe(TabKind::TEXT)
        ->and($this->workspace->active->content->session->left)->toBe('/left/b')
        ->and(($this->bar)()->findById('folders.open-row'))->toBeNull();
});

it('reads two real folders in worker threads while the loop turns', function () {
    $made = new FolderFixture;
    $made->file('left/src/deep/same.txt', 3, 1000);
    $made->file('right/src/deep/same.txt', 3, 1000);
    $made->file('left/src/newer.txt', 3, 5000);
    $made->file('right/src/newer.txt', 3, 1000);
    $made->file('right/there.txt', 3, 1000);
    $loop = $this->app->get('event-loop');

    try {
        $tab = $this->workspace->start(Session::folders($made->at('left'), $made->at('right')));
        $this->app->make(FolderReader::class)->follow($tab);
        $giveUp = $loop->at(60, fn () => throw new RuntimeException('The folders were not read.'));
        $settle = fn () => $loop->until(fn () => ! $tab->content->tree->isReading());
        $settle();
        $row = fn (string $name) => MemoryFolders::row($tab->content->tree, $name);

        expect(MemoryFolders::shown($tab->content->tree))->toBe(['src', 'there.txt'])
            ->and($row('src/newer.txt')->status)->toBe(Status::LEFT_NEWER)
            ->and($row('src/deep/same.txt')->status)->toBe(Status::SAME)
            ->and($row('there.txt')->status)->toBe(Status::RIGHT_ORPHAN);

        // A path that leads nowhere is shown as such, not thrown.
        $this->workspace->changeSession($tab, Session::folders($made->at('left'), $made->at('nowhere')));
        $settle();
        expect($tab->content->tree->root->error(Side::RIGHT))->toBe(ReadError::NOT_FOUND)
            ->and($this->app->make(Sessions::class)->recent())->toHaveCount(2);
        $giveUp->cancel();
    } finally {
        $made->remove();
    }
});
