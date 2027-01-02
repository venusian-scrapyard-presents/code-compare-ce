<?php

use App\Folders\Reach;
use App\Folders\Side;
use App\Folders\Sync\Direction;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Structure;
use App\Text\Reporting\Extent;
use App\Text\Reporting\Format;
use App\Workspace\FolderDialog;
use App\Workspace\FolderTransferCounter;
use App\Workspace\Forms\ExcludeForm;
use App\Workspace\Forms\FolderTransferForm;
use App\Workspace\Forms\Form;
use App\Workspace\Forms\NewFolderForm;
use App\Workspace\Forms\PermissionsForm;
use App\Workspace\Forms\RenameForm;
use App\Workspace\Forms\ReportForm;
use App\Workspace\Forms\SyncForm;
use App\Workspace\Forms\TouchForm;
use App\Workspace\SyncCounter;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\StandInWindow;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TransferApp;

/*
 * The dialogs in which a form about the selected files is filled in: what each shows, and that what is done in
 * it reaches the form.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->it = new TransferApp;
    $this->folders = $this->it->folders;
    $this->window = new StandInWindow;

    foreach (['a1.txt' => 'one', 'a2.txt' => 'two', 'src/b.log' => 'three'] as $name => $text) {
        $this->folders->write("left/{$name}", $text);
    }

    $this->folders->write('right/a1.txt', 'another', 9000);
    $this->folders->write('right/theirs.txt', 'theirs');
    $this->folders->folder('out');
    $this->tab = $this->it->open();
    $this->picked = function (string ...$rows): array {
        $this->it->select(Side::LEFT, ...$rows);

        return $this->it->comparison()->picked();
    };
    $this->show = function (FolderDialog $dialog, Form $form): object {
        $view = new ($this->app->make(Sharp::class)->view("components.{$dialog->value}"))()->assign(['form' => $form]);
        $this->answers = $this->window->holdInDialog($view, $this->app);

        return $view;
    };
    $this->parts = function (object $view) use (&$parts): array {
        $parts = function (Element $in) use (&$parts): array {
            $found = [];

            foreach (array_filter($in->children()) as $child) {
                $found = [...$found, ...(is_null($child->named()) ? [] : [$child->named() => $child]), ...$parts($child)];
            }

            return $found;
        };

        return $parts($view->render());
    };

    // What an element was made with, which it keeps to itself.
    $this->of = fn (Element $element, string $what): mixed => (fn () => $this->{$what})->call($element);
    $this->canStart = fn (object $view): bool => ($this->of)(($this->parts)($view)['start'], 'enabled') ?? true;
});

afterEach(function () {
    $this->it->remove();
    StoredApp::end($this);
});

it('opens, and answers that it is agreed to only once it can be, or that it is cancelled', function (FolderDialog $dialog, Closure $make, Closure $fill) {
    $form = $make->call($this);
    $view = ($this->show)($dialog, $form);
    $parts = ($this->parts)($view);
    expect($parts)->toHaveKeys(['title', 'cancel', 'start']);

    if (! $form->canStart()) {
        $view->start();
        expect($this->answers)->toHaveCount(0);
    }

    $fill->call($this, $form);
    $this->it->settle();
    $view->render();
    $view->start();
    expect($this->answers)->toHaveCount(1)->and($this->answers[0]->answer)->toBeTrue();

    $view = ($this->show)($dialog, $form);
    $view->cancel();
    expect($this->answers[0]->cancelled)->toBeTrue();
})->with([
    'rename' => [FolderDialog::RENAME, fn () => new RenameForm($this->it->comparison()->tree, ($this->picked)('a1.txt')), fn (Form $form) => $form->mask = 'b.txt'],
    'attributes' => [FolderDialog::PERMISSIONS, fn () => new PermissionsForm($this->it->comparison()->tree, ($this->picked)('a1.txt')), fn (Form $form) => $form->set(0002, true)],
    'touch' => [FolderDialog::TOUCH, fn () => new TouchForm($this->it->comparison()->tree, ($this->picked)('a1.txt'), new DateTimeZone('UTC')), fn () => null],
    'exclude' => [FolderDialog::EXCLUDE, fn () => new ExcludeForm(array_column(($this->picked)('a1.txt'), 0)), fn () => null],
    'new folder' => [FolderDialog::NEW_FOLDER, fn () => new NewFolderForm($this->it->comparison()), fn (Form $form) => $form->name = 'new'],
    'to a folder' => [FolderDialog::TO_FOLDER, function () {
        ($this->picked)('a1.txt');
        $counter = new FolderTransferCounter($this->it->workspace, $this->tab, $this->it->loop, Action::COPY, Side::LEFT);
        $counter->start();
        $this->it->settle();

        return new FolderTransferForm($counter);
    }, fn (Form $form) => $form->goTo($this->folders->at('out'))],
    'report' => [FolderDialog::REPORT, fn () => new ReportForm([['/a', '/b']]), fn () => null],
    'synchronize' => [FolderDialog::SYNCHRONIZE, function () {
        $this->it->comparison()->selection->selectAll();

        return new SyncForm(new SyncCounter($this->it->workspace, $this->tab, $this->it->loop, Direction::MIRROR_RIGHT), true, true);
    }, fn (Form $form) => $form->counter->start()],
]);

it('shows what becomes of each name as the rule is written', function () {
    $view = ($this->show)(FolderDialog::RENAME, $form = new RenameForm($this->it->comparison()->tree, ($this->picked)('a1.txt', 'a2.txt')));
    $view->name('b?.md');
    expect($view->examples())->toBe(['a1.txt  →  b1.md', 'a2.txt  →  b2.md'])->and(($this->canStart)($view))->toBeTrue();

    $view->choose(1);
    expect(($this->parts)($view))->toHaveKeys(['pattern', 'replacement'])->not->toHaveKey('mask');

    $view->findPattern('(');
    expect($view->examples())->toBe([])->and(($this->canStart)($view))->toBeFalse();

    $view->findPattern('^a');
    $view->replaceWith('c');
    expect($view->examples())->toBe(['a1.txt  →  c1.txt', 'a2.txt  →  c2.txt'])->and($form->usesPattern)->toBeTrue();
});

it('asks for one name with no rule about it', function () {
    $view = ($this->show)(FolderDialog::RENAME, new RenameForm($this->it->comparison()->tree, ($this->picked)('a1.txt')));

    expect(($this->parts)($view))->toHaveKey('mask')->not->toHaveKeys(['ways', 'names']);
});

it('has a box for each permission, and sets the one that is checked', function () {
    chmod($this->folders->at('left/a1.txt'), 0600);
    chmod($this->folders->at('left/a2.txt'), 0644);
    $view = ($this->show)(FolderDialog::PERMISSIONS, $form = new PermissionsForm($this->it->comparison()->tree, ($this->picked)('a1.txt', 'a2.txt')));
    $box = fn (int $bit) => ($this->parts)($view)["bit-{$bit}"];
    expect([($this->of)($box(0400), 'checked'), ($this->of)($box(0040), 'checked'), ($this->of)($box(0040), 'label')])->toBe([true, false, 'Read (some)']);

    $box(0040)->handlers()['change'](true);
    expect($form->has(0040))->toBeTrue()->and(($this->of)($box(0040), 'label'))->toBe('Read');
});

it('offers the time of the other side only when there is one', function () {
    $view = ($this->show)(FolderDialog::TOUCH, $form = new TouchForm($this->it->comparison()->tree, ($this->picked)('a1.txt'), new DateTimeZone('UTC')));
    expect(($this->parts)($view))->toHaveKeys(['ways', 'time']);

    $view->choose(1);
    expect($form->takesOther)->toBeTrue()->and(($this->parts)($view))->not->toHaveKey('time');

    $view->choose(0);
    $view->type('nonsense');
    expect(($this->canStart)($view))->toBeFalse();

    $alone = ($this->show)(FolderDialog::TOUCH, new TouchForm($this->it->comparison()->tree, ($this->picked)('a2.txt'), new DateTimeZone('UTC')));
    expect(($this->parts)($alone))->not->toHaveKey('ways');
});

it('says which masks an exclusion adds', function () {
    $view = ($this->show)(FolderDialog::EXCLUDE, $form = new ExcludeForm([$this->it->row('src/b.log')]));
    $view->choose(2);

    expect($form->reach)->toBe(Reach::EXTENSION)->and($view->place())->toBe(2)
        ->and(($this->of)(($this->parts)($view)['masks'], 'text'))->toBe('Adds -*.log to the filter');
});

it('makes a folder on the sides that are checked', function () {
    $this->it->comparison()->selection->clear();
    $view = ($this->show)(FolderDialog::NEW_FOLDER, $form = new NewFolderForm($this->it->comparison()));
    $view->name('new');
    $view->choose(Side::LEFT, false);
    expect($form->sides)->toBe([Side::RIGHT]);

    $view->choose(Side::RIGHT, false);
    expect(($this->canStart)($view))->toBeFalse();
});

it('takes a folder that is typed or chosen, and lays the items out as it is told', function () {
    $this->folders->write('out/b.log', 'there', 2_000_000);
    ($this->picked)('src/b.log');
    $counter = new FolderTransferCounter($this->it->workspace, $this->tab, $this->it->loop, Action::MOVE, Side::LEFT);
    $counter->start();
    $this->it->settle();
    $view = ($this->show)(FolderDialog::TO_FOLDER, new FolderTransferForm($counter));

    // Return takes what is typed first, and only the next one starts.
    $view->type($this->folders->at('out'));
    $view->accept($this->folders->at('out'));
    $this->it->settle();
    expect($counter->folder)->toBe($this->folders->at('out'))->and($this->answers)->toHaveCount(0)
        ->and($view->replaced())->toBe('Replaces 1 file there, 1 of them newer.')
        ->and($view->amount())->toStartWith('1 file(s), 0 folder(s)');

    $view->layOut(array_search(Structure::BASE, Structure::cases(), true));
    $this->it->settle();
    expect($counter->plan()->items[0]->to)->toBe('src/b.log')->and($view->replaced())->toBe(' ');

    $view->browse();
    expect($this->window->request->choose)->toBe(OpenKind::FOLDERS);
    $this->window->answer(new OpenAnswered('main', $this->folders->at('right')));
    expect($counter->folder)->toBe($this->folders->at('right'));

    $this->it->settle();
    $view->accept($this->folders->at('right'));
    expect($this->answers)->toHaveCount(1);
});

it('has the report written as it is told', function () {
    $view = ($this->show)(FolderDialog::REPORT, $form = new ReportForm([['/a', '/b'], ['/c', '/d']]));
    $view->writeAs(1);
    $view->show(2);

    expect([$form->format, $form->extent])->toBe([Format::TEXT, Extent::DIFFERENCES])
        ->and(($this->of)(($this->parts)($view)['pairs'], 'text'))->toBe('2 pairs of files');
});

it('says what a synchronization copies and deletes, and has Return delete nothing for good', function () {
    $this->it->comparison()->selection->selectAll();
    $counter = new SyncCounter($this->it->workspace, $this->tab, $this->it->loop, Direction::MIRROR_RIGHT);
    $view = ($this->show)(FolderDialog::SYNCHRONIZE, new SyncForm($counter, true, true));
    expect($view->amounts())->toBe(['Counting…'])->and(($this->canStart)($view))->toBeFalse();

    $counter->start();
    $this->it->settle();
    $amounts = $view->amounts();
    expect($amounts)->toHaveCount(2)
        ->and($amounts[0])->toStartWith('Copy to the right: 3 file(s), 1 folder(s)')->toEndWith('replacing 1')
        ->and($amounts[1])->toStartWith('Delete on the right: 1 file(s), 0 folder(s)')
        ->and($view->roles())->toBe(['cancel' => ButtonRole::CANCEL, 'start' => ButtonRole::DEFAULT]);

    $view->useTrash(false);
    expect($view->roles())->toBe(['cancel' => ButtonRole::DEFAULT_CANCEL, 'start' => ButtonRole::NORMAL])
        ->and(($this->parts)($view))->toHaveKey('for-good');
});

it('says so when there is nothing to synchronize', function () {
    $this->it->select(Side::LEFT, 'a2.txt');
    $counter = new SyncCounter($this->it->workspace, $this->tab, $this->it->loop, Direction::UPDATE_LEFT);
    $view = ($this->show)(FolderDialog::SYNCHRONIZE, new SyncForm($counter, true, true));
    $counter->start();
    $this->it->settle();

    expect($view->amounts())->toBe(['There is nothing to do: what is selected is alike already.'])
        ->and(($this->canStart)($view))->toBeFalse()
        ->and(($this->parts)($view))->not->toHaveKeys(['to-trash', 'for-good']);
});
