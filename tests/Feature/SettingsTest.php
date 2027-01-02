<?php

use App\Commands\Registry;
use App\Drawing\ColorSets;
use App\Drawing\Palette;
use App\Window\WindowLook;
use App\Sessions\AppearanceChoice;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\Saving\Backups;
use App\Text\Saving\PairSource;
use App\Text\Side;
use App\Workspace\TextSaver;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Windows\WindowAppearanceChanged;
use Surface\Contracts\Windowing\Appearance;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\StoredApp;

/*
 * The settings without a window: the command and the menus, the choice, and the colours that follow it.
 */

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->folder = $this->files->at('backups');
    $this->app = StoredApp::boot(fn ($app) => $app['config']->set('backups.folder', $this->folder));
    $this->window = fn (): string => $this->app['config']['colors.window'];
    $this->painted = fn (): int => Palette::configured()->color('window');
    $this->view = function (): object {
        $class = $this->app->make(Sharp::class)->view('views.settings.index');

        return new $class;
    };
    $this->elements = function (Element $in): array {
        $found = [];

        foreach (array_filter($in->children()) as $child) {
            $found = [...$found, ...(is_null($child->named()) ? [] : [$child->named() => $child]), ...($this->elements)($child)];
        }

        return $found;
    };

    // What an element was made with, which it keeps to itself.
    $this->shown = fn (Element $element, string $part): mixed => (fn () => $this->{$part})->call($element);
});

afterEach(function () {
    $this->files->remove();
    StoredApp::end($this);
});

it('has Settings under About, with its key, in the place of the standard item', function () {
    $command = $this->app->make(Registry::class)->get('app.settings');
    $items = $this->app['config']['ui-toolkits.menus.default']->menus()[0]->items;

    expect($command->title)->toBe('Settings…')
        ->and($command->shortcut)->toBe('Primary+,')
        ->and($command->replaces)->toBe('standard.preferences')
        ->and($items[0])->toBeInstanceOf(About::class)
        ->and($items[1])->toBeInstanceOf(Item::class)
        ->and($items[1]->id)->toBe('app.settings')
        ->and($items[1]->shortcut->toSpec())->toBe('Primary+,')
        ->and($items[1]->enabled)->toBeTrue();
});

it('gives the settings a bar whose Close closes that window, and with no command on tabs', function () {
    $bar = $this->app['config']['ui-toolkits.menus.aliases.settings'];

    expect($bar->findById('standard.close-window'))->toBeInstanceOf(StandardItem::class)
        ->and($bar->findById('standard.close-window')->shortcut->toSpec())->toBe('Primary+W')
        ->and($bar->findById('app.quit'))->toBeInstanceOf(Item::class)
        ->and($bar->findById('tabs.close'))->toBeNull();

    // With no such window open there is nothing to close.
    $this->app['signals']->dispatch(new MenuItemClicked('settings', 'standard.close-window'));
});

it('starts dark on a first launch, and after that in what was chosen before', function () {
    expect($this->app['config']['ui-toolkits.window.appearance'])->toBe('dark')
        ->and(($this->window)())->toBe('#1E1E1E')
        ->and(($this->painted)())->toBe(0xFF1E1E1E);

    $this->app->make(AppSettings::class)->rememberAppearance(AppearanceChoice::LIGHT);
    $this->app->make(WindowLook::class)->connect();

    expect($this->app['config']['ui-toolkits.window.appearance'])->toBe('light')
        ->and(($this->window)())->toBe('#FFFFFF')
        ->and(($this->painted)())->toBe(0xFFFFFFFF);
});

it('takes the colours for what the main window is drawn as, whatever made it so', function () {
    $this->app['signals']->dispatch(new WindowAppearanceChanged('main', Appearance::LIGHT));
    $this->app['signals']->dispatch(new WindowAppearanceChanged('main', Appearance::DARK));
    expect($this->app['config']['colors'])->toBe($this->app->make(ColorSets::class)->for(Appearance::DARK))
        ->and(($this->painted)())->toBe(0xFF1E1E1E);

    // The settings window says so too, and it is the main one that is painted.
    $this->app['signals']->dispatch(new WindowAppearanceChanged('settings', Appearance::LIGHT));
    expect(($this->window)())->toBe('#1E1E1E');

    $this->app['signals']->dispatch(new WindowAppearanceChanged('main', Appearance::LIGHT));
    expect(($this->window)())->toBe('#FFFFFF');
});

it('shows the choice that holds, and stores another as it is chosen', function () {
    $class = $this->app->make(Sharp::class)->view('views.settings.index');
    $view = new $class;

    expect($view->choices())->toBe(['Light', 'Dark', 'System (auto)'])
        ->and($view->place())->toBe(1);

    $view->choose(2);

    expect($view->place())->toBe(2)
        ->and($this->app->make(AppSettings::class)->appearance())->toBe(AppearanceChoice::SYSTEM);

    $view->render();
});

it('has a section for saving under the one for appearance, and shows one of them at a time', function () {
    $view = ($this->view)();

    expect($view->sections())->toBe(['appearance' => 'Appearance', 'saving' => 'Saving'])
        ->and(array_keys(($this->elements)($view->render())))
        ->toContain('section-appearance', 'section-saving', 'appearance', 'choices')->not->toContain('saving', 'keep-backups', 'backups-folder');

    ($this->elements)($view->render())['section-open-saving']->handlers()['click']();

    expect($view->section)->toBe('saving')
        ->and(array_keys(($this->elements)($view->render())))
        ->toContain('section-appearance', 'section-saving', 'saving', 'keep-backups', 'backups-folder')->not->toContain('appearance', 'choices');
});

it('has a check box for backups that is off at first, with the folder they are kept in under it', function () {
    $view = ($this->view)();
    $view->show('saving');
    $saving = ($this->elements)($view->render());

    expect(require dirname(__DIR__, 2).'/config/backups.php')->toBe(['folder' => storage_path('app/private/backups'), 'keep' => 5])
        ->and($this->app->make(Backups::class))->toEqual(new Backups($this->folder, 5))
        ->and(($this->shown)($saving['keep-backups'], 'label'))->toBe('Keep a backup of a file before saving over it')
        ->and(($this->shown)($saving['keep-backups'], 'checked'))->toBeFalse()
        ->and($view->keepsBackups())->toBeFalse()
        ->and(($this->shown)($saving['backups-folder'], 'text'))->toBe($this->folder)
        ->and(array_search('backups-folder', array_keys($saving), true))->toBe(array_search('keep-backups', array_keys($saving), true) + 1);
});

it('keeps a backup from the next save after the box is checked, and none once it is cleared', function () {
    $path = $this->files->write("a\n");
    $other = $this->files->write("b\n", 'other.txt');
    $tab = $this->app->make(Workspace::class)->start(Session::text($path, $other));
    $tab->content->load(new EditableComparison(new PairSource($path, $other)->read()));
    $tab->content->begin();
    $tab->content->finish();
    $save = function (string $typed) use ($tab): void {
        $tab->content->editing->insert(Side::LEFT, Position::inLine(0), $typed);
        $this->app->make(TextSaver::class)->save($tab, Side::LEFT);
    };
    $kept = fn (): array => array_map(file_get_contents(...), $this->app->make(Backups::class)->of($path));
    $view = ($this->view)();
    $view->show('saving');
    $check = fn (bool $on) => ($this->elements)($view->render())['keep-backups']->handlers()['change']($on);

    $save('x');
    expect(file_get_contents($path))->toBe("xa\n")
        ->and(file_exists($this->folder))->toBeFalse();

    $check(true);
    $save('y');
    expect($this->app->make(AppSettings::class)->keepsBackups())->toBeTrue()
        ->and(($this->shown)(($this->elements)($view->render())['keep-backups'], 'checked'))->toBeTrue()
        ->and(file_get_contents($path))->toBe("yxa\n")
        ->and($kept())->toBe(["xa\n"])
        ->and(dirname($this->app->make(Backups::class)->of($path)[0], 2))->toBe($this->folder);

    $check(false);
    $save('z');
    expect($this->app->make(AppSettings::class)->keepsBackups())->toBeFalse()
        ->and(file_get_contents($path))->toBe("zyxa\n")
        ->and($kept())->toBe(["xa\n"]);
});
