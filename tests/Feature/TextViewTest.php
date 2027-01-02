<?php

use App\Commands\Registry;
use App\Gigs\AlignText;
use App\Gigs\ReadPair;
use App\Gigs\RecoverPair;
use App\Gigs\ReloadSide;
use App\Sessions\Session;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\PendingReload;
use App\Text\Encoding;
use App\Text\Recovery\RecoverySource;
use App\Text\Saving\PairSource;
use App\Text\Side;
use App\Workspace\Questions;
use App\Workspace\TextReader;
use App\Workspace\TextWork;
use App\Workspace\Workspace;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\ClockedLoop;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\GigPool;
use Tests\Fixtures\StandInWindow;
use Tests\Fixtures\StoredApp;

/*
 * What the text view does with the pointer, its menus, drops and the two strips beside the text, and what it
 * draws. Its canvas is 1003 by 60 points, where a pane is 500 wide.
 */

beforeEach(function () {
    $this->loop = ClockedLoop::make();
    $this->questions = new AnsweredQuestions;
    $this->app = StoredApp::boot(function ($app): void {
        $app->registerInstance('event-loop', $this->loop);
        $app->registerInstance(Questions::class, $this->questions);
    });

    // No fonts are loaded here, which a view that is drawn would rightly log.
    $this->app['config']->set('logging.default', 'null');
    $this->workspace = $this->app->make(Workspace::class);
    $this->registry = $this->app->make(Registry::class);
    $this->window = new StandInWindow;
    $this->files = new ByteFiles;
    $this->pool = new GigPool($this->loop);
    $this->app->registerSingleton(TextReader::class, fn () => new TextReader(
        $this->workspace, $this->pool, $this->loop,
        fn (PairSource $source) => new ReadPair($source), fn (PendingAlignment $lines) => new AlignText($lines),
        fn (PendingReload $reload) => new ReloadSide($reload), fn (RecoverySource $source) => new RecoverPair($source),
    ));
    $this->show = function (object $tab): void {
        $this->tab = $tab;
        $class = $this->app->make(Sharp::class)->view('components.text-view');
        $this->view = new $class()->assign(['tab' => $tab]);
        $this->name = $this->view->viewName();
        $this->window->putOnCanvas($this->view->sheet()->surface, $this->name, 1003, 60);
        $this->window->putOnCanvas($this->view->thumbnail()->surface, "{$this->name}-thumbnail", 31, 114);
        $this->window->putOnCanvas($this->view->details()->surface, "{$this->name}-details", 1003, 40);
        $this->view->attached(1003, 60, 1.0);
        $this->loop->turns(4);
        $this->view->thumbnailAttached(31, 114, 1.0);
        $this->view->detailsAttached(1003, 40, 1.0);
        $this->loop->turns(2);
        $this->window->hold($this->view);
    };

    // Rows as `EditedPairs` writes them, which count as read.
    $this->open = function (array $rows): void {
        $tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
        $tab->content->load(EditedPairs::aligned($rows));
        $tab->content->begin();
        $tab->content->finish();
        $this->workspace->touch($tab);
        ($this->show)($tab);
    };
    $this->openFiles = function (string $left, string $right): void {
        ($this->show)($this->workspace->start(Session::text($this->files->write($left, 'left.txt'), $this->files->write($right, 'right.txt'))));
    };
    $this->press = fn (float $x, float $y, PointerButton $button = PointerButton::LEFT) => $this->view->pressed($x, $y, $button, 1, new Modifiers);
    $this->textAt = fn (Side $side): float => $this->view->layout()->text($side)->x + 1.0;
    $this->y = fn (int $row): float => ($row + 0.5) * $this->view->layout()->rowHeight;
    $this->caretShows = fn (): bool => Closure::bind(fn () => array_any(
        $this->scene()->rows, fn (object $look) => ! is_null($look->left?->caret) || ! is_null($look->right?->caret),
    ), $this->view, $this->view::class)();
});

afterEach(function () {
    $this->files->remove();
    StoredApp::end($this);
});

it('opens the menu of the text where it is clicked, and the caret goes there', function () {
    ($this->open)(['a|a', 'b1|b2', 'c|c']);
    ($this->press)(($this->textAt)(Side::RIGHT), ($this->y)(1), PointerButton::RIGHT);
    $selection = $this->tab->content->selection;

    expect([$selection->side, $selection->row])->toBe([Side::RIGHT, 1])
        ->and($this->window->menuOn)->toEndWith("{$this->name}.body.sides.panes.lines")
        ->and($this->window->menuIds())->toContain('text.copy-to-other', 'text.cut', 'text.copy', 'text.paste', 'text.select-section')
        ->and($this->window->menuIds(enabled: true))->toContain('text.copy-to-other', 'text.select-section');
});

it('begins with no files, takes one on each side, and compares them once both are there', function () {
    ($this->show)($this->workspace->start($this->workspace->textSession('', '')));
    expect($this->view->failure())->toBe('')->and($this->view->showsProgress())->toBeFalse();
    ($this->press)(($this->textAt)(Side::LEFT), 5.0);
    $this->view->entered('x');

    foreach ([[Side::LEFT, 'left.txt', "a\nb"], [Side::RIGHT, 'right.txt', "a\nc"]] as [$side, $name, $text]) {
        $this->view->openOn($side);
        $this->window->answer(new OpenAnswered('main', $this->files->write($text, $name)));
        $this->loop->turns(6);
    }

    expect($this->tab->content->sections)->toBe([1, 0])
        ->and($this->tab->content->editing->comparison->left->text())->toBe("a\nb")
        ->and($this->workspace->recent())->toHaveCount(1);
});

it('opens the menu of a gap on its bar, and none on the splitter', function () {
    ($this->open)(['a|a', 'b|b', 'c1|c2']);
    ($this->press)(501.0, 5.0, PointerButton::RIGHT);
    expect($this->window->menu)->toBeNull();

    $this->registry->run('text.show-differences');
    ($this->press)(40.0, 3.0, PointerButton::RIGHT);
    expect($this->window->menuIds())->toBe(['text.expand-gap', 'text.hidden-counts'])
        ->and($this->tab->content->bar)->toBe(0);

    $this->registry->run('text.expand-gap');
    ($this->press)(40.0, 3.0, PointerButton::RIGHT);
    expect($this->window->menuIds())->toBe(['text.collapse-gap', 'text.hidden-counts']);
});

it('has a menu on the thumbnail', function () {
    ($this->open)(['a|a', 'b|c']);
    $this->view->thumbnailPressed(10.0, 20.0, PointerButton::RIGHT, 1, new Modifiers);

    expect($this->window->menuIds())->toBe(['text.thumbnail-scrolling', 'text.hide-thumbnail'])
        ->and($this->window->menuOn)->toEndWith("{$this->name}.body.overview.thumbnail");
});

it('goes along with the pointer on the thumbnail while the button is held', function () {
    ($this->open)(array_fill(0, 200, 'a|a'));
    $row = fn () => $this->tab->content->selection->row;
    $this->view->thumbnailPressed(12.0, 57.0, PointerButton::LEFT, 1, new Modifiers);
    $pressed = $row();
    $this->view->thumbnailMoved(12.0, 80.0, [PointerButton::LEFT], new Modifiers);
    $moved = $row();
    $this->view->thumbnailMoved(12.0, 20.0, [], new Modifiers);

    expect($moved)->toBeGreaterThan($pressed)->and($row())->toBe($moved);
});

it('scrolls the text with a wheel on the thumbnail, or the thumbnail when that scrolls by itself', function () {
    ($this->open)(array_fill(0, 300, 'a|a'));
    $top = fn () => $this->tab->content->viewport->top;
    $this->view->thumbnailScrolled(0.0, -5.0, false, 10.0, 10.0, new Modifiers);
    expect($top())->toBe(5.0);

    $this->registry->run('text.thumbnail-scrolling');
    $before = $this->view->overview()->top;
    $this->view->thumbnailScrolled(0.0, -5.0, false, 10.0, 10.0, new Modifiers);
    expect($this->view->overview()->top)->toBe($before + 15.0)->and($top())->toBe(5.0);

    $this->view->thumbnailScrolled(0.0, -7.0, true, 10.0, 10.0, new Modifiers);
    expect($this->view->overview()->top)->toBe($before + 22.0);
});

it('moves the two lines of the details sideways, and the text with them up and down', function () {
    ($this->open)([str_repeat('x', 2000).'|'.str_repeat('x', 1999).'y', ...array_fill(0, 20, 'a|a')]);
    $text = $this->tab->content;
    expect($text->detailsAcross->last())->toBeGreaterThan(0.0);

    $this->view->detailsScrolled(30.0, 0.0, true, 10.0, 10.0, new Modifiers);
    expect([$text->detailsAcross->top, $text->viewport->top])->toBe([30.0, 0.0]);

    $this->view->detailsScrolled(0.0, -2.0, false, 10.0, 10.0, new Modifiers);
    expect([$text->detailsAcross->top, $text->viewport->top])->toBe([30.0, 2.0]);

    $this->view->scrollDetailsTo(0.0);
    expect($text->detailsAcross->top)->toBe(0.0);
});

it('goes on selecting while a drag is held past the lower edge, and stops when it is let go', function () {
    ($this->open)(array_fill(0, 40, 'a|a'));
    $text = $this->tab->content;
    ($this->press)(3.0, 5.0);
    $this->view->moved(3.0, 95.0, [PointerButton::LEFT], new Modifiers);
    $atFirst = count($text->selection->rows($text->rows));

    $this->loop->advance(0.2);
    $later = count($text->selection->rows($text->rows));
    expect($later)->toBeGreaterThan($atFirst);

    $this->view->released(3.0, 95.0, PointerButton::LEFT, 1, new Modifiers);
    $top = $text->viewport->top;
    $this->loop->advance(1.0);
    expect($text->viewport->top)->toBe($top)
        ->and($text->selection->rows($text->rows))->toHaveCount($later);
});

it('has the caret blink while the text has the keyboard, and shows it again with every move', function () {
    ($this->open)(['abc|abc']);
    $this->view->focused();
    expect(($this->caretShows)())->toBeTrue();

    $this->loop->advance(0.6);
    expect(($this->caretShows)())->toBeFalse();

    $this->loop->advance(0.6);
    expect(($this->caretShows)())->toBeTrue();

    $this->loop->advance(0.6);
    ($this->press)(($this->textAt)(Side::LEFT), ($this->y)(0));
    expect(($this->caretShows)())->toBeTrue();
});

it('knows whether it has the keyboard, so that the keys of the menus reach the text only then', function () {
    ($this->open)(['a|a']);
    $this->view->focused();
    expect($this->tab->content->hasKeyboard)->toBeTrue();

    $this->view->blurred();
    expect($this->tab->content->hasKeyboard)->toBeFalse();
});

it('opens another file through the panel, in the folder of the one that is there', function () {
    ($this->openFiles)("a\n", "b\n");
    $other = $this->files->write("other\n", 'other.txt');
    $this->view->openOn(Side::RIGHT);
    expect($this->window->request->folder)->toBe(dirname($other));

    $this->window->answer(new OpenAnswered('main', null));
    expect(basename($this->tab->content->session->right))->toBe('right.txt');

    $this->view->openOn(Side::RIGHT);
    $this->window->answer(new OpenAnswered('main', $other));
    $this->loop->turns(4);

    expect($this->tab->content->session->right)->toBe($other)
        ->and(basename($this->tab->content->session->left))->toBe('left.txt');
});

it('lets go of a path that was typed and not accepted', function () {
    ($this->open)(['a|a']);
    $this->view->typePath(Side::LEFT, '/elsewhere.txt');
    expect($this->view->typedPath(Side::LEFT))->toBe('/elsewhere.txt');

    $this->view->restorePath(Side::LEFT);
    expect($this->view->typedPath(Side::LEFT))->toBe('/left.txt');
});

it('asks before a dropped file takes the place of unsaved text, and keeps the text when told to', function () {
    ($this->openFiles)("a\n", "b\n");
    $other = $this->files->write("other\n", 'other.txt');
    $this->tab->content->selection->place(Side::LEFT, 0, 0);
    $this->view->entered('mine ');

    $this->questions->answers = ['Cancel'];
    $this->view->dropped(Side::RIGHT, [$other]);
    expect($this->questions->asked)->toHaveCount(1)
        ->and(basename($this->tab->content->session->right))->toBe('right.txt')
        ->and($this->view->isUnsaved(Side::LEFT))->toBeTrue();

    $this->questions->answers = ['Discard'];
    $this->view->dropped(Side::RIGHT, [$other]);
    expect($this->tab->content->session->right)->toBe($other)
        ->and(file_get_contents($this->files->at('left.txt')))->toBe("a\n");
});

it('saves the side whose button is pressed', function () {
    ($this->openFiles)("a\n", "b\n");
    $this->tab->content->selection->place(Side::LEFT, 0, 0);
    $this->view->entered('mine ');
    $this->view->save(Side::LEFT);

    expect(file_get_contents($this->files->at('left.txt')))->toBe("mine a\n")
        ->and(file_get_contents($this->files->at('right.txt')))->toBe("b\n")
        ->and($this->view->isUnsaved(Side::LEFT))->toBeFalse();
});

it('offers every encoding in a menu, with the one that was chosen checked, and reads the file in another', function () {
    ($this->openFiles)("caf\xE9\n", "caf\xE9\n");
    $checked = fn () => array_values(array_column(array_filter($this->window->menu->items, fn (object $item) => $item instanceof Toggle && $item->checked), 'id'));
    $this->view->openEncodings(Side::LEFT);
    expect($this->window->menuIds())->toHaveCount(1 + count(Encoding::cases()))
        ->and($checked())->toBe(['encoding.'])
        ->and($this->window->menuOn)->toEndWith("{$this->name}.body.sides.files.file-LEFT.encoding");

    $this->window->choose(null);
    $before = $this->pool->gigs;
    expect($checked())->toBe(['encoding.']);

    $wanted = array_find(Encoding::cases(), fn (Encoding $one) => $one !== $this->tab->content->editing->comparison->left->encoding);
    $this->window->hold($this->view);
    $this->view->openEncodings(Side::LEFT);
    $this->window->choose("encoding.{$wanted->name}");
    $this->loop->turns(6);
    $this->view->openEncodings(Side::LEFT);

    expect(count($this->pool->gigs))->toBe(count($before) + 1)
        ->and($this->tab->content->editing->comparison->left->encoding)->toBe($wanted)
        ->and($checked())->toBe(["encoding.{$wanted->name}"]);
});

it('shows that files are being read until they are', function () {
    $this->pool->holds = true;
    ($this->openFiles)("a\n", "b\n");
    expect($this->tab->content->doing)->toBe(TextWork::READ)->and($this->view->showsProgress())->toBeTrue();

    $this->pool->release();
    $this->loop->turns(4);
    expect($this->view->showsProgress())->toBeFalse();
});

it('draws the text, its thumbnail and its details, and a pane that a file is dragged over', function () {
    ($this->open)(['a|a', 'b1|b2']);
    $plain = $this->window->frame($this->name);
    expect($plain)->not->toBe('')
        ->and($this->window->frame("{$this->name}-thumbnail"))->not->toBe('')
        ->and($this->window->frame("{$this->name}-details"))->not->toBe('');

    $this->view->hovered(Side::RIGHT);
    $this->loop->turns();
    expect($this->window->frame($this->name))->toContain('fill-rect 503 0 500 60')->and($plain)->not->toContain('fill-rect 503 0 500 60');

    $this->view->hovered(null);
    $this->loop->turns();
    expect($this->window->frame($this->name))->toBe($plain);
});

it('marks a line in the thumbnail once it is edited, and another way once it is saved', function () {
    ($this->openFiles)("a\nb\n", "a\nb\n");
    $frame = fn () => $this->window->frame("{$this->name}-thumbnail");
    $plain = $frame();
    $this->tab->content->selection->place(Side::LEFT, 0, 0);
    $this->view->entered('x');
    $this->loop->advance(0.1);
    $edited = $frame();
    $this->view->save(Side::LEFT);
    $this->loop->turns(2);

    expect($edited)->not->toBe($plain)->and($frame())->not->toBe($edited);
});

it('reads the files again when the path that is there is accepted', function () {
    ($this->openFiles)("a\n", "b\n");
    file_put_contents($this->files->at('right.txt'), "other\n");
    $this->view->acceptPath(Side::RIGHT, $this->files->at('right.txt'));
    $this->loop->turns(4);

    expect($this->tab->content->editing->comparison->right->toBytes())->toBe("other\n");
});

it('has the caret on a row that shows when an undo leads to one that a filter hides now', function () {
    ($this->open)(['a|a', 'b|b', 'c1|c2', 'd|d']);
    $this->tab->content->selection->place(Side::LEFT, 2, 2);
    $this->view->entered('x');
    $this->tab->content->selection->place(Side::LEFT, 0, 0);
    $this->view->entered('y');
    $this->registry->run('text.show-differences');
    $this->view->commanded(TextCommand::UNDO, null);

    expect($this->tab->content->rows->has($this->tab->content->selection->row))->toBeTrue()
        ->and($this->tab->content->editing->comparison->left->line(0)->text)->toBe('a');
});

it('draws the newest picture once the painter is free, and all of it again after a frame that failed', function () {
    ($this->open)(['a|a', 'b|b']);
    $frames = fn () => $this->window->submitted($this->name);
    $before = $frames();
    $this->window->isPainting = true;
    $this->view->hovered(Side::RIGHT);
    $this->loop->turns();
    expect($frames())->toBe($before);

    $this->window->isPainting = false;
    $this->window->painted($this->name, new PaintingFrameResult(true));
    $this->loop->turns();
    expect($frames())->toBe($before + 1)
        ->and($this->window->frame($this->name))->toContain('fill-rect 503 0 500 60');

    // The picture is the same, but the last frame of it was lost.
    $this->window->painted($this->name, PaintingFrameResult::failed('It was lost.'));
    $this->view->sheet()->draw();
    $this->loop->turns();
    expect($frames())->toBe($before + 2);

    $this->view->sheet()->draw();
    $this->loop->turns();
    expect($frames())->toBe($before + 2);
});
