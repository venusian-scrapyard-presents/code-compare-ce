<?php

use App\Commands\Registry;
use App\Sessions\Session;
use App\Text\Viewing\Ruler;
use App\Views\FolderKeys;
use App\Views\KeyEffect;
use App\Views\TextKeys;
use App\Workspace\Clipboard;
use App\Workspace\FolderBrowser;
use App\Workspace\Questions;
use App\Workspace\TextBrowser;
use App\Workspace\TextEditor;
use App\Workspace\Workspace;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;

/*
 * What the keys do in the two compare views, with no view: the system's editing commands as they reach the
 * browsers, the editor and the app's commands.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);
    $this->commands = $this->app->make(Registry::class);
});

afterEach(fn () => StoredApp::end($this));

describe('in a text comparison', function () {
    beforeEach(function () {
        $this->tab = $this->workspace->start(Session::text('/left.php', '/right.php'));
        $this->text = $this->tab->content;
        $this->text->measure(new Ruler(10.0, 4), 15.0);
        $this->text->load(EditedPairs::aligned(['first line|first line', 'one two|one too', 'last|last']));

        // The files count as read, so nothing typed has to wait for them.
        $this->text->begin();
        $this->text->finish();
        $this->text->see(5.0, 100.0);
        $this->keys = new TextKeys(
            new TextBrowser($this->workspace, $this->tab),
            new TextEditor($this->workspace, $this->tab, $this->app->make(Clipboard::class), $this->app->make(Questions::class)),
            $this->commands,
        );
        $this->caret = fn () => [$this->text->selection->row, $this->text->selection->offset];
        $this->line = fn (int $row) => $this->text->text($this->text->selection->side, $row);
    });

    it('moves the caret by what the system asks, and says that it moved', function () {
        expect($this->keys->carryOut(TextCommand::MOVE, TextMotion::DOWN))->toBe(KeyEffect::MOVED)
            ->and(($this->caret)())->toBe([1, 0]);

        $this->keys->carryOut(TextCommand::MOVE, TextMotion::WORD_RIGHT);
        expect(($this->caret)())->toBe([1, 3]);

        $this->keys->carryOut(TextCommand::MOVE, TextMotion::LINE_END);
        expect(($this->caret)())->toBe([1, 7]);

        // To the system these two scroll. Here they move the caret.
        $this->keys->carryOut(TextCommand::SCROLL, TextMotion::DOCUMENT_END);
        expect(($this->caret)()[0])->toBe(2);

        $this->keys->carryOut(TextCommand::SCROLL, TextMotion::DOCUMENT_START);
        expect(($this->caret)())->toBe([0, 0]);
    });

    it('selects when the system says select', function () {
        $this->keys->carryOut(TextCommand::SELECT, TextMotion::LINE_RIGHT);

        expect($this->text->selection->isEmpty())->toBeFalse()->and(($this->caret)())->toBe([0, 10]);
    });

    it('says that it moved for a motion that moves nothing here', function () {
        expect($this->keys->carryOut(TextCommand::MOVE, null))->toBe(KeyEffect::MOVED)->and(($this->caret)())->toBe([0, 0]);
    });

    it('deletes by what the system asks, and says that the text is another', function () {
        $this->keys->carryOut(TextCommand::MOVE, TextMotion::LINE_END);

        expect($this->keys->carryOut(TextCommand::DELETE, TextMotion::WORD_BACKWARD))->toBe(KeyEffect::EDITED)
            ->and(($this->line)(0))->toBe('first ');

        $this->keys->carryOut(TextCommand::DELETE, TextMotion::BACKWARD);
        expect(($this->line)(0))->toBe('first');

        $this->keys->carryOut(TextCommand::DELETE, TextMotion::LINE_START);
        expect(($this->line)(0))->toBe('');
    });

    it('breaks a line and puts in a tab', function () {
        $this->keys->carryOut(TextCommand::MOVE, TextMotion::WORD_RIGHT);

        expect($this->keys->carryOut(TextCommand::NEW_LINE, null))->toBe(KeyEffect::EDITED)
            ->and(($this->line)(0))->toBe('first')
            ->and($this->keys->carryOut(TextCommand::TAB, null))->toBe(KeyEffect::EDITED);
    });

    it('leaves what the app has a command for to that command', function () {
        $this->keys->carryOut(TextCommand::DELETE, TextMotion::FORWARD);
        expect(($this->line)(0))->toBe('irst line');

        expect($this->keys->carryOut(TextCommand::UNDO, null))->toBe(KeyEffect::NOTHING)
            ->and(($this->line)(0))->toBe('first line')
            ->and($this->keys->carryOut(TextCommand::REDO, null))->toBe(KeyEffect::NOTHING)
            ->and(($this->line)(0))->toBe('irst line')
            ->and($this->keys->carryOut(TextCommand::SELECT_ALL, null))->toBe(KeyEffect::NOTHING)
            ->and($this->text->selection->isEmpty())->toBeFalse();
    });

    it('does nothing for a command it has no use for', function () {
        expect($this->keys->carryOut(TextCommand::LINE_BREAK, null))->toBe(KeyEffect::NOTHING)
            ->and(($this->line)(0))->toBe('first line');
    });

    it('tells Return with Control from Return with Option, which are one command to the system', function () {
        $this->keys->press(Key::ENTER, new Modifiers(control: true), false);
        expect(count($this->text->editing->comparison))->toBe(4)->and(($this->line)(1))->toBe('');

        $wasEditing = $this->text->display->fullEdit;
        $this->keys->press(Key::ENTER, new Modifiers(alt: true), false);
        expect($this->text->display->fullEdit)->toBe(! $wasEditing);

        // Neither, both, another key, or Command with them: nothing.
        $this->keys->press(Key::ENTER, new Modifiers, false);
        $this->keys->press(Key::ENTER, new Modifiers(control: true, alt: true), false);
        $this->keys->press(Key::ENTER, new Modifiers(control: true, meta: true), false);
        expect(count($this->text->editing->comparison))->toBe(4)->and($this->text->display->fullEdit)->toBe(! $wasEditing);
    });
});

describe('in a folder comparison', function () {
    beforeEach(function () {
        $this->tab = $this->workspace->start(Session::folders('/left', '/right'));
        $this->tab->content->load(new MemoryFolders(
            ['lib' => ['m' => '1'], 'a' => '1', 'b' => '1', 'c' => '1'],
            ['lib' => ['m' => '1'], 'a' => '1', 'b' => '2', 'c' => '1'],
        )->readTree());
        $this->tab->content->viewport->hold(4, 4.0);
        $this->keys = new FolderKeys(new FolderBrowser($this->workspace, $this->tab), $this->commands);
        $this->current = fn () => $this->tab->content->selection->current()?->name();
    });

    it('moves the current row, and says that it moved', function () {
        expect($this->keys->carryOut(TextCommand::MOVE, TextMotion::DOWN))->toBe(KeyEffect::MOVED)
            ->and(($this->current)())->toBe('lib');

        $this->keys->carryOut(TextCommand::MOVE, TextMotion::DOWN);
        expect(($this->current)())->toBe('a');

        // To the system these scroll. Here they move the current row.
        $this->keys->carryOut(TextCommand::SCROLL, TextMotion::DOCUMENT_END);
        expect(($this->current)())->toBe('c');

        $this->keys->carryOut(TextCommand::SCROLL, TextMotion::DOCUMENT_START);
        expect(($this->current)())->toBe('lib');
    });

    it('extends the selection when the system says select', function () {
        $this->keys->carryOut(TextCommand::MOVE, TextMotion::DOWN);
        $this->keys->carryOut(TextCommand::SELECT, TextMotion::DOWN);
        $this->keys->carryOut(TextCommand::SELECT, TextMotion::DOWN);

        expect(array_map(fn ($row) => $row->name(), $this->tab->content->selection->rows()))->toBe(['lib', 'a', 'b']);
    });

    it('opens the folder of the current row on Return, through the command', function () {
        $this->keys->carryOut(TextCommand::MOVE, TextMotion::DOWN);

        expect($this->keys->carryOut(TextCommand::NEW_LINE, null))->toBe(KeyEffect::NOTHING)
            ->and($this->tab->content->selection->current()->isOpen)->toBeTrue();
    });

    it('keeps the selection to one side on Shift with an arrow to that side', function () {
        $this->keys->carryOut(TextCommand::MOVE, TextMotion::DOWN);
        $this->keys->carryOut(TextCommand::SELECT, TextMotion::RIGHT);
        $row = $this->tab->content->selection->current();

        expect($this->tab->content->selection->has($row, App\Folders\Side::RIGHT))->toBeTrue()
            ->and($this->tab->content->selection->has($row, App\Folders\Side::LEFT))->toBeFalse();
    });
});
