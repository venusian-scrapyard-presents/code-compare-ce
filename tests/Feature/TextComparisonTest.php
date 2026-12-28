<?php

use App\Commands\Registry;
use App\Commands\TextCommands;
use App\Gigs\AlignText;
use App\Gigs\ReadPair;
use App\Gigs\RecoverPair;
use App\Gigs\ReloadSide;
use App\Window\CommandMenus;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use App\Sessions\TextFilter;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\PendingReload;
use App\Text\Recovery\RecoverySource;
use App\Text\Saving\PairSource;
use App\Text\Side;
use App\Workspace\TabKind;
use App\Workspace\TextReader;
use App\Workspace\Workspace;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemToggled;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\GigPool;
use Tests\Fixtures\StoredApp;

/*
 * Text comparisons end to end with no window: the commands through the menus, real files read by a worker,
 * and the view as it describes itself.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);
    $this->registry = $this->app->make(Registry::class);
    $this->bar = fn (): MenuBar => $this->app['config']['ui-toolkits.menus.default'];
    $this->files = new ByteFiles;
    $this->rows = ['a|a', 'b1|b2', 'c|c', '~|d', 'e|e', 'f|f', 'g|g', 'h|h'];
    $this->load = function (?array $rows = null): object {
        $tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
        $tab->content->load(EditedPairs::aligned($rows ?? $this->rows));

        // They count as read, and nothing is to be read from disk.
        $tab->content->begin();
        $tab->content->finish();
        $this->workspace->touch($tab);

        return $tab;
    };

    // The view of a tab with a canvas of 1003 by 60 points, where four rows fit. Its files are read here.
    $this->pool = new GigPool($this->app->get('event-loop'));
    $this->view = function (object $tab): Component {
        // No fonts are loaded here, which a view that is drawn would rightly log.
        $this->app['config']->set('logging.default', 'null');
        $this->app->registerSingleton(TextReader::class, fn ($app) => new TextReader(
            $this->workspace, $this->pool, $app->get('event-loop'),
            fn (PairSource $source) => new ReadPair($source), fn (PendingAlignment $lines) => new AlignText($lines),
            fn (PendingReload $reload) => new ReloadSide($reload), fn (RecoverySource $source) => new RecoverPair($source),
        ));
        $class = $this->app->make(Sharp::class)->view('components.text-view');
        $view = new $class()->assign(['tab' => $tab]);
        $view->attached(1003, 60, 1.0);

        return $view;
    };
});

afterEach(function () {
    $this->files->remove();
    $this->app->get('thread-workers')->shutDown();
    StoredApp::end($this);
});

/** The element with a name in what a text view renders. */
function partOf(Element $in, string $name): ?Element
{
    foreach (array_filter($in->children()) as $child) {
        $found = $child->named() === $name ? $child : partOf($child, $name);

        if (! is_null($found)) {
            return $found;
        }
    }

    return null;
}

it('puts the text commands in the menus while a text comparison is active, and those of context menus nowhere', function () {
    ($this->load)();
    $bar = ($this->bar)();

    foreach (TextCommands::all() as $command) {
        $item = $bar->findById($command->id);

        if (is_null($command->group) && is_null($command->replaces)) {
            expect($item)->toBeNull();

            continue;
        }

        expect($item)->toBeInstanceOf(is_null($command->checked) ? Item::class : Toggle::class)
            ->and($item->shortcut?->toSpec())->toBe($command->shortcut)
            ->and($item->enabled)->toBe($this->registry->isEnabled($command->id));
    }

    $this->workspace->home();
    expect(($this->bar)()->findById('text.reload'))->toBeNull();
});

it('makes a context menu of commands, with check marks and lines', function () {
    $tab = ($this->load)();
    $tab->content->bar = 0;
    $items = $this->app->make(CommandMenus::class)->contextMenu('Gap', TextCommands::barMenu(false))->items;

    expect(array_map(fn (object $item) => $item::class, $items))->toBe([Item::class, Separator::class, Toggle::class])
        ->and($items[0]->id)->toBe('text.expand-gap')
        ->and($items[0]->enabled)->toBeFalse()
        ->and($items[2]->checked)->toBeTrue();
});

it('works on the comparison through the menus', function () {
    $text = ($this->load)()->content;
    $signals = $this->app['signals'];

    $signals->dispatch(new MenuItemToggled('main', 'text.show-differences', true));
    expect($text->rows->rows())->toBe([1, 3])
        ->and($this->app->make(Sessions::class)->recent(SessionKind::TEXT)[0]->settings->filter)->toBe(TextFilter::DIFFERENCES)
        ->and(($this->bar)()->findById('text.show-differences')->checked)->toBeTrue();

    // The caret was on a row that is hidden now, and went to the first that is shown.
    $signals->dispatch(new MenuItemClicked('main', 'text.next-section'));
    expect($text->selection->rows($text->rows))->toBe([3])
        ->and(($this->bar)()->findById('text.select-section')->enabled)->toBeTrue();
});

it('opens a session with the filter it was left with', function () {
    ($this->load)();
    $this->registry->run('text.show-same');
    $this->registry->run('tabs.close');
    $tab = $this->workspace->start($this->app->make(Sessions::class)->recent(SessionKind::TEXT)[0]);
    $tab->content->load(EditedPairs::aligned($this->rows));

    expect($tab->kind())->toBe(TabKind::TEXT)
        ->and($tab->content->rows->rows())->toBe([0, 2, 4, 5, 6, 7]);
});

it('reads two real files in a worker thread while the loop turns, and aligns them again', function () {
    $left = $this->files->write("one\ntwo\nthree\n", 'left.txt');
    $right = $this->files->write("one\n2\nthree\n", 'right.txt');
    $loop = $this->app->get('event-loop');
    $tab = $this->workspace->start(Session::text($left, $right));
    $this->app->make(TextReader::class)->follow($tab);
    $giveUp = $loop->at(60, fn () => throw new RuntimeException('The files were not read.'));
    $settle = fn () => $loop->until(fn () => is_null($tab->content->doing) && is_null($tab->content->wanted));
    $settle();

    expect(EditedPairs::rows($tab->content->editing))->toBe(['one|one', 'two|2', 'three|three', '|'])
        ->and($tab->content->selection->row)->toBe(1);

    $this->files->write("one\ntwo\nthree\n", 'right.txt');
    $this->registry->run('text.reload');
    $settle();
    expect($tab->content->sections)->toBe([0, 0]);

    $this->registry->run('text.recompare');
    $settle();
    expect($tab->content->notice)->toBeNull()
        ->and($tab->content->sections)->toBe([0, 0]);

    // A path that leads nowhere is shown as such, not thrown.
    $this->workspace->changeSession($tab, Session::text($left, $this->files->at('nowhere')));
    $settle();
    expect($tab->content->error(Side::RIGHT))->toContain('does not exist');
    $giveUp->cancel();
});

it('shows the paths, the scroll bars and the status', function () {
    $view = ($this->view)(($this->load)());
    $tree = $view->render();

    expect($tree->named())->toBe('text-view-1')
        ->and($view->typedPath(Side::RIGHT))->toBe('/right.txt')
        ->and($view->status()->result)->toBe('2 difference section(s)')
        ->and($view->failure())->toBe('')
        ->and($view->text()->viewport->last())->toBe(4.0)
        ->and(partOf($tree, 'lines')->handlers())->toHaveKeys(['press', 'move', 'release', 'scroll', 'text', 'command', 'keyPress', 'drop'])
        ->and(partOf($tree, 'details'))->not->toBeNull()
        ->and(partOf($tree, 'details-across'))->not->toBeNull()
        ->and(partOf($tree, 'place-LEFT'))->not->toBeNull()
        ->and(partOf($tree, 'file-RIGHT'))->not->toBeNull()
        ->and(partOf($tree, 'across-LEFT'))->not->toBeNull()
        ->and(partOf($tree, 'across-RIGHT'))->not->toBeNull();
});

it('takes the pointer and the keyboard', function () {
    $tab = ($this->load)();
    $text = $tab->content;
    $view = ($this->view)($tab);
    $layout = $view->layout();
    $right = $layout->text(Side::RIGHT)->x;
    $none = new Modifiers;

    $view->pressed($right + 1.0, 20.0, PointerButton::LEFT, 1, $none);
    $view->released($right + 1.0, 20.0, PointerButton::LEFT, 1, $none);
    expect([$text->selection->side, $text->selection->row, $text->selection->offset])->toBe([Side::RIGHT, 1, 0]);

    $view->commanded(TextCommand::SELECT, TextMotion::LINE_RIGHT);
    expect($text->selection->ends())->toBe([[1, 0], [1, 2]]);

    // From the gutter down over the rows, with the text following past the lower edge.
    $view->pressed(3.0, 5.0, PointerButton::LEFT, 1, $none);
    $view->moved(3.0, 35.0, [PointerButton::LEFT], $none);
    expect($text->selection->rows($text->rows))->toBe([0, 1, 2]);

    $view->moved(3.0, 95.0, [PointerButton::LEFT], $none);
    $loop = $this->app->get('event-loop');
    $giveUp = $loop->at(20, fn () => throw new RuntimeException('The text did not follow.'));
    $loop->until(fn () => $text->viewport->top === 4.0);
    $giveUp->cancel();
    $view->released(3.0, 95.0, PointerButton::LEFT, 1, $none);
    expect($text->selection->rows($text->rows))->toBe(range(0, 7));
});

it('types, deletes and breaks lines with the keyboard', function () {
    $tab = ($this->load)();
    $view = ($this->view)($tab);
    $rows = fn () => EditedPairs::rows($tab->content->editing);
    $tab->content->selection->place(Side::LEFT, 0, 1);
    expect($tab->isChanged())->toBeFalse();

    $view->entered('x');
    $view->entered('y');
    expect($rows()[0])->toBe('axy|a')->and($tab->isChanged())->toBeTrue();

    $view->commanded(TextCommand::DELETE, TextMotion::BACKWARD);
    $view->commanded(TextCommand::NEW_LINE, null);
    $view->commanded(TextCommand::TAB, null);
    expect(array_slice($rows(), 0, 2))->toBe(['ax|a', "\t|~"]);

    $view->commanded(TextCommand::BACK_TAB, null);
    $view->commanded(TextCommand::UNDO, null);
    expect($rows()[1])->toBe("\t|~");

    $view->commanded(TextCommand::DELETE, TextMotion::LINE_START);
    expect($rows()[1])->toBe('|~');
});

it('tells Return with Control or Option apart by the key', function () {
    $tab = ($this->load)();
    $view = ($this->view)($tab);
    $rows = fn () => EditedPairs::rows($tab->content->editing);
    $tab->content->selection->place(Side::LEFT, 0, 1);

    $view->keyed(Key::ENTER, new Modifiers(control: true), false);
    $view->commanded(TextCommand::LINE_BREAK, null);
    expect(array_slice($rows(), 0, 3))->toBe(['a|a', '|~', 'b1|b2'])
        ->and($tab->content->selection->row)->toBe(1);

    $tab->content->selection->place(Side::LEFT, 0, 1);
    $view->keyed(Key::ENTER, new Modifiers(shift: true, control: true), false);
    expect(array_slice($rows(), 0, 2))->toBe(['|~', 'a|a']);

    $view->keyed(Key::ENTER, new Modifiers, false);
    $view->keyed(Key::ENTER, new Modifiers(alt: true), true);
    expect($rows())->toHaveCount(10)->and($tab->content->display->fullEdit)->toBeTrue();

    $view->keyed(Key::ENTER, new Modifiers(alt: true), false);
    expect($tab->content->display->fullEdit)->toBeFalse();
});

it('copies a section with the button in the gutter, and keeps the pointer from selecting with it', function () {
    $tab = ($this->load)();
    $view = ($this->view)($tab);
    $none = new Modifiers;
    $height = $view->layout()->rowHeight;

    $view->pressed(5.0, 1.5 * $height, PointerButton::LEFT, 1, $none);
    $view->moved(5.0, 3.5 * $height, [PointerButton::LEFT], $none);
    $view->released(5.0, 3.5 * $height, PointerButton::LEFT, 1, $none);

    expect(EditedPairs::rows($tab->content->editing)[1])->toBe('b1|b1')
        ->and($tab->content->selection->isEmpty())->toBeTrue()
        ->and($tab->isChanged())->toBeTrue()
        ->and($view->isUnsaved(Side::RIGHT))->toBeTrue()
        ->and($view->isUnsaved(Side::LEFT))->toBeFalse();

    // Beside a row without a button the gutter selects, as ever.
    $view->pressed(5.0, 2.5 * $height, PointerButton::LEFT, 1, $none);
    expect($tab->content->selection->rows($tab->content->rows))->toBe([2]);
});

it('does not compare another file while the unsaved text was not let go', function () {
    $tab = ($this->load)();
    $view = ($this->view)($tab);
    $text = $tab->content;
    $view->entered('x');

    // With no window there is nobody to ask, which is a Cancel.
    $view->acceptPath(Side::LEFT, '/other.txt');
    $view->dropped(Side::RIGHT, [__FILE__]);
    expect($tab->content)->toBe($text)->and($text->path(Side::LEFT))->toBe('/left.txt');
});

it('shows the names of the steps in the Edit menu, in the place of its standard items', function () {
    $tab = ($this->load)();
    $view = ($this->view)($tab);
    $edit = fn () => array_find(($this->bar)()->menus(), fn (object $menu) => $menu->title === 'Edit');
    expect(array_map(fn (object $item) => $item->key(), array_slice($edit()->items, 0, 6)))
        ->toBe(['text.undo', 'text.redo', null, 'text.cut', 'text.copy', 'text.paste']);

    $view->entered('x');
    expect(($this->bar)()->findById('text.undo')->label)->toBe('Undo Insert')
        ->and(($this->bar)()->findById('text.undo')->enabled)->toBeTrue();

    // A path has the keyboard now.
    $view->blurred();
    $this->workspace->touch($tab);
    expect(array_map(fn (object $item) => $item->key(), array_slice($edit()->items, 0, 6)))
        ->toBe(['standard.undo', 'standard.redo', null, 'standard.cut', 'standard.copy', 'standard.paste'])
        ->and(($this->bar)()->findById('standard.select-all'))->not->toBeNull()
        ->and(($this->bar)()->findById('text.select-all'))->toBeNull();

    $view->focused();
    $this->workspace->touch($tab);
    expect(($this->bar)()->findById('text.select-all')->shortcut->toSpec())->toBe('Primary+A')
        ->and(($this->bar)()->findById('standard.select-all'))->toBeNull();
});

it('says above each side what file it has', function () {
    $left = $this->files->write("one\r\ntwo\r\n", 'left.txt');
    $right = $this->files->write("one\n", 'right.txt');
    $view = ($this->view)($this->workspace->start(Session::text($left, $right)));
    $loop = $this->app->get('event-loop');
    $giveUp = $loop->at(20, fn () => throw new RuntimeException('The files were not read.'));
    $loop->until(fn () => ! is_null($view->text()->editing));
    $giveUp->cancel();

    expect($view->fileFacts(Side::LEFT))->toEndWith('10 bytes     Everything Else')
        ->and([$view->encodingOf(Side::LEFT), $view->endingOf(Side::LEFT)])->toBe(['Unicode (UTF-8)', 'DOS'])
        ->and($view->fileFacts(Side::RIGHT))->toEndWith('4 bytes     Everything Else')
        ->and([$view->encodingOf(Side::RIGHT), $view->endingOf(Side::RIGHT)])->toBe(['Unicode (UTF-8)', 'UNIX']);
});

it('scrolls both sides together, down by rows and sideways by points', function () {
    $long = str_repeat('x', 200);
    $view = ($this->view)(($this->load)([...array_fill(0, 20, 'a|a'), "{$long}|short"]));
    $text = $view->text();
    $none = new Modifiers;

    // A wheel counts in lines, a touchpad in points. Towards the person, the list goes down.
    $view->scrolled(0.0, -3.0, false, 10.0, 10.0, $none);
    expect($text->viewport->top)->toBe(3.0);

    $view->scrolled(40.0, 15.0, true, 10.0, 10.0, $none);
    expect($text->viewport->top)->toBe(2.0)
        ->and($text->across->top)->toBe(40.0)
        ->and($view->layout()->left)->toBe(40.0);

    $view->scrolled(-500.0, 0.0, true, 10.0, 10.0, $none);
    expect($text->across->top)->toBe(0.0);

    $view->scrollAcrossTo(100_000.0);
    expect($text->across->top)->toBe($text->across->last());
});

it('shares the width out with the splitter, and what is above and below follows', function () {
    $view = ($this->view)(($this->load)());
    expect($view->isShared())->toBeFalse()->and($view->paneSize(Side::LEFT))->toBeNull();

    $view->pressed(501.0, 10.0, PointerButton::LEFT, 1, new Modifiers);
    $view->moved(300.0, 10.0, [PointerButton::LEFT], new Modifiers);
    $view->released(300.0, 10.0, PointerButton::LEFT, 1, new Modifiers);

    expect($view->text()->share)->toBe(300)
        ->and($view->paneSize(Side::LEFT))->toBe([300.0, 0.0])
        ->and($view->paneSize(Side::RIGHT))->toBeNull()
        ->and($view->text()->selection->isEmpty())->toBeTrue();
});

it('opens and closes a gap with a click on its bar', function () {
    $tab = ($this->load)();
    $view = ($this->view)($tab);
    $this->registry->run('text.show-differences');
    expect($tab->content->rows->rows())->toBe([1, 3]);

    $view->pressed(40.0, 3.0, PointerButton::LEFT, 1, new Modifiers);
    expect($tab->content->rows->rows())->toBe([0, 1, 3]);

    $view->pressed(40.0, 3.0, PointerButton::LEFT, 1, new Modifiers);
    expect($tab->content->rows->rows())->toBe([1, 3]);
});

it('goes where the thumbnail is clicked', function () {
    $tab = ($this->load)(array_fill(0, 200, 'a|a'));
    $view = ($this->view)($tab);
    $view->thumbnailAttached(31, 114, 1.0);
    $view->thumbnailPressed(12.0, 57.0, PointerButton::LEFT, 1, new Modifiers);

    // Half way down a hundred points for two hundred rows.
    expect($tab->content->selection->row)->toBe(100)
        ->and($tab->content->viewport->top)->toBe(97.0)
        ->and($view->overview()->last())->toBe(0.0);

    // One that scrolls follows the text, and can be scrolled away from it while the text rests.
    $this->registry->run('text.thumbnail-scrolling');
    expect($view->overview()->top)->toBe(1.0);

    $view->scrollThumbnailTo(60.0);
    expect($view->overview()->top)->toBe(60.0)
        ->and($tab->content->viewport->top)->toBe(97.0);

    $view->scrollTo(20.0);
    expect($view->overview()->top)->toBe(20.0);
});

it('says for a side that it has no file, or why its file could not be read', function () {
    $tab = $this->workspace->start(Session::text($this->files->at('nowhere'), ''));
    $view = ($this->view)($tab);
    expect($tab->content->doing)->not->toBeNull();

    $loop = $this->app->get('event-loop');
    $giveUp = $loop->at(20, fn () => throw new RuntimeException('Nothing came of the files.'));
    $loop->until(fn () => is_null($tab->content->doing));
    $giveUp->cancel();

    expect($view->failure())->toContain('nowhere')->toContain('does not exist')
        ->and($view->render())->toBeInstanceOf(Element::class);
});
