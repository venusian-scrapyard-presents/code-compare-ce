<?php

use App\Folders\ContentResult;
use App\Folders\Row;
use App\Folders\Side as FolderSide;
use App\Folders\Status;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use App\Text\Encoding;
use App\Text\Side;
use App\Workspace\TextWork;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts;
    $this->questions = $this->texts->questions;
    $this->results = [];
    $this->save = fn (Side $side = Side::LEFT) => $this->texts->saver->save($this->tab, $side, function (bool $isSaved): void {
        $this->results[] = $isSaved;
    });
    $this->saveAs = fn (Side $side = Side::LEFT) => $this->texts->saver->saveAs($this->tab, $side, function (bool $isSaved): void {
        $this->results[] = $isSaved;
    });
});

afterEach(function () {
    foreach (glob("{$this->texts->files->path}/*") as $path) {
        chmod($path, 0755);
    }

    $this->texts->files->remove();
    StoredApp::end($this);
});

it('writes the side, and the tab loses its mark', function () {
    $this->tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($this->tab, Side::LEFT, 'x');
    expect($this->tab->isChanged())->toBeTrue();

    ($this->save)();
    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("xa\n")
        ->and($this->texts->onDisk($this->tab, Side::RIGHT))->toBe("b\n")
        ->and($this->tab->isChanged())->toBeFalse()
        ->and($this->results)->toBe([true])
        ->and($this->questions->asked)->toBe([]);

    // There is nothing to write, which is as good.
    ($this->save)();
    expect($this->results)->toBe([true, true]);
});

it('asks before it replaces what another program wrote', function () {
    $this->tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");

    $this->questions->answers = ['Cancel'];
    ($this->save)();
    expect($this->questions->asked)->toBe(['Replace “file.txt”?'])
        ->and($this->texts->onDisk($this->tab, Side::LEFT))->toBe("theirs\n")
        ->and($this->tab->isChanged())->toBeTrue()
        ->and($this->results)->toBe([false]);

    $this->questions->answers = ['Replace'];
    ($this->save)();
    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("xa\n")
        ->and($this->results)->toBe([false, true]);
});

it('asks before it writes to a file that is protected, also after another question', function () {
    $this->tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");
    chmod($this->tab->content->path(Side::LEFT), 0444);

    $this->questions->answers = ['Replace', 'Save'];
    ($this->save)();
    expect($this->questions->asked)->toBe(['Replace “file.txt”?', 'Save “file.txt” although it is write-protected?'])
        ->and($this->texts->onDisk($this->tab, Side::LEFT))->toBe("xa\n")
        ->and($this->results)->toBe([true]);
});

it('asks for another place when nothing can be written there, and loses nothing when none is given', function () {
    $this->tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($this->tab, Side::LEFT, 'x');
    chmod($this->texts->files->at('left'), 0555);

    $this->questions->answers = [null];
    ($this->save)();
    expect($this->questions->asked)->toBe(['path file.txt'])
        ->and($this->tab->content->notice)->toContain('could not be saved')
        ->and($this->tab->content->editing->comparison->left->toBytes())->toBe("xa\n")
        ->and($this->tab->isChanged())->toBeTrue()
        ->and($this->results)->toBe([false]);

    $this->questions->answers = [$this->texts->files->at('elsewhere.txt')];
    ($this->save)();
    expect(file_get_contents($this->texts->files->at('elsewhere.txt')))->toBe("xa\n")
        ->and($this->tab->isChanged())->toBeFalse()
        ->and($this->tab->content->notice)->toBeNull();
});

it('offers encodings that hold the text when its own cannot', function () {
    $this->tab = $this->texts->open("caf\xE9\n", "b\n");
    expect($this->tab->content->editing->comparison->left->encoding)->toBe(Encoding::WINDOWS_1252);
    $this->texts->type($this->tab, Side::LEFT, '世');

    $this->questions->answers = ['Cancel'];
    ($this->save)();
    expect($this->questions->asked)->toBe(['Save “file.txt” in another encoding?'])
        ->and($this->questions->questions[0]->detail)->toContain('世')
        ->and($this->texts->onDisk($this->tab, Side::LEFT))->toBe("caf\xE9\n")
        ->and($this->results)->toBe([false]);

    $this->questions->answers = ['Save as UTF-8'];
    ($this->save)();
    expect($this->texts->onDisk($this->tab, Side::LEFT))->toBe("世café\n")
        ->and($this->tab->content->editing->comparison->left->encoding)->toBe(Encoding::UTF_8);
});

it('says why a file with damaged bytes is not written', function () {
    $this->tab = $this->texts->open("a\n", "b\n");
    $path = $this->tab->content->path(Side::LEFT);
    file_put_contents($path, "\xFF\xFEa\0\0\xD8\n\0");
    $this->tab = $this->texts->read($this->texts->workspace->start(Session::text($path, $path)));
    unlink($path);
    $this->tab->content->editing->checkFile(Side::LEFT);
    ($this->save)();

    expect($this->tab->content->notice)->toContain('cannot be edited')
        ->and($this->results)->toBe([false]);
});

it('saves under another name, which the tab then goes by, with its texts and history', function () {
    $this->tab = $this->texts->open("a\n", "b\n");
    $this->texts->type($this->tab, Side::RIGHT, 'x');
    $content = $this->tab->content;
    $new = $this->texts->files->at('new.txt');

    $this->questions->answers = [$new];
    ($this->saveAs)(Side::RIGHT);
    expect(file_get_contents($new))->toBe("xb\n")
        ->and($this->tab->content)->toBe($content)
        ->and($content->path(Side::RIGHT))->toBe($new)
        ->and($content->editing->canUndo())->toBeTrue()
        ->and($this->tab->title())->toContain('new.txt')
        ->and(new Sessions()->recent(SessionKind::TEXT)[0]->right)->toBe($new)
        ->and(file_get_contents($this->texts->files->at('right/file.txt')))->toBe("b\n");

    // The next save goes there too.
    $this->texts->type($this->tab, Side::RIGHT, 'y');
    ($this->save)(Side::RIGHT);
    expect(file_get_contents($new))->toBe("yxb\n");
});

describe('in a folder comparison', function () {
    beforeEach(function () {
        $files = $this->texts->files;
        $files->folder('old');
        $files->folder('new');
        touch($files->write("one\ntwo\n", 'old/a.txt'), 1_700_000_000);
        touch($files->write("one\n2\n", 'new/a.txt'), 1_600_000_000);
        $files->write("alone\n", 'old/only.txt');
        $this->folders = $this->texts->workspace->start(Session::folders($files->at('old'), $files->at('new')));
        $this->texts->folders->follow($this->folders);
        $this->texts->loop->turns(6);
        $this->tree = $this->folders->content->tree;
        $this->row = fn (string $name): Row => array_find($this->tree->visible(0, $this->tree->visibleCount()), fn (Row $row) => $row->name() === $name);
        $this->openRow = fn (string $name) => $this->tab = $this->texts->read($this->texts->workspace->openRow($this->folders, ($this->row)($name)));
    });

    it('gives the row its status again', function () {
        $row = ($this->row)('a.txt');
        expect($row->status)->toBe(Status::LEFT_NEWER);
        ($this->openRow)('a.txt');

        // The right file is newer now, and the texts still differ.
        $this->texts->type($this->tab, Side::RIGHT, 'x');
        ($this->save)(Side::RIGHT);
        $this->texts->loop->turns(6);
        expect(($this->row)('a.txt'))->toBe($row)
            ->and($row->status)->toBe(Status::RIGHT_NEWER)
            ->and($row->contentResult)->toBe(ContentResult::IMPORTANT_DIFFERENCES);

        // Once they are alike the row says so, whatever their times.
        $this->tab->content->editing->copy(Side::LEFT, [0, 1, 2]);
        ($this->save)(Side::RIGHT);
        $this->texts->loop->turns(6);
        expect($row->contentResult)->toBe(ContentResult::BINARY_SAME)
            ->and($row->status)->toBe(Status::SAME);
    });

    it('says nothing of the contents while the other side is unsaved', function () {
        ($this->openRow)('a.txt');
        $this->texts->type($this->tab, Side::LEFT, 'y');
        $this->texts->type($this->tab, Side::RIGHT, 'x');
        ($this->save)(Side::RIGHT);
        $this->texts->loop->turns(6);

        expect(($this->row)('a.txt')->contentResult)->toBe(ContentResult::NOT_COMPARED)
            ->and(($this->row)('a.txt')->status)->toBe(Status::RIGHT_NEWER);
    });

    it('reads the folder once more when it was being read as the file was saved', function () {
        ($this->openRow)('a.txt');
        $this->texts->type($this->tab, Side::RIGHT, 'x');
        $this->texts->pool->holds = true;
        $this->tree->refresh();
        $this->texts->workspace->touch($this->folders);

        // The listing under way is of the folder before the save.
        $this->texts->pool->holds = false;
        $this->texts->pool->release();
        ($this->save)(Side::RIGHT);
        $this->texts->loop->turns(10);

        expect(($this->row)('a.txt')->contentResult)->toBe(ContentResult::IMPORTANT_DIFFERENCES)
            ->and(($this->row)('a.txt')->pair->right->size)->toBe(7);
    });

    it('leaves the row alone once the side has another file', function () {
        ($this->openRow)('a.txt');
        $this->questions->answers = [$this->texts->files->at('copy.txt')];
        ($this->saveAs)(Side::RIGHT);

        expect($this->texts->workspace->rowOf($this->tab))->toBeNull()
            ->and($this->texts->workspace->folderTabOf($this->tab))->toBe($this->folders);

        // So the row can be opened anew.
        expect($this->texts->workspace->openRow($this->folders, ($this->row)('a.txt')))->not->toBe($this->tab);
    });

    it('makes the missing file of a row by copying across and saving, and not before', function () {
        $row = ($this->row)('only.txt');
        $path = $this->texts->files->at('new/only.txt');
        ($this->openRow)('only.txt');
        $text = $this->tab->content;
        expect($row->status)->toBe(Status::LEFT_ORPHAN)
            ->and($text->path(Side::RIGHT))->toBe($path)
            ->and($text->editing->isReadOnly(Side::RIGHT))->toBeFalse()
            ->and($this->tab->isChanged())->toBeFalse();

        $text->editing->copy(Side::LEFT, array_keys($text->editing->comparison->rows()));
        expect($this->tab->isChanged())->toBeTrue()->and(file_exists($path))->toBeFalse();

        ($this->save)(Side::RIGHT);
        $this->texts->loop->turns(8);
        expect($this->questions->asked)->toBe([])
            ->and(file_get_contents($path))->toBe("alone\n")
            ->and(($this->row)('only.txt'))->toBe($row)
            ->and($this->tree->path($row, FolderSide::RIGHT))->toBe($path)
            ->and($row->contentResult)->toBe(ContentResult::BINARY_SAME)
            ->and($row->status)->toBe(Status::SAME)
            ->and($this->texts->workspace->rowOf($this->tab))->toBe($row);
    });

    it('reads both files of such a row again without a word about the one that is not there', function () {
        ($this->openRow)('only.txt');
        $this->tab->content->ask(TextWork::READ);
        $this->texts->workspace->touch($this->tab);
        $this->texts->loop->turns(4);

        expect($this->tab->content->notice)->toBeNull()
            ->and($this->tab->content->editing->path(Side::RIGHT))->toBe($this->texts->files->at('new/only.txt'))
            ->and($this->tab->content->editing->isReadOnly(Side::RIGHT))->toBeFalse();
    });

    it('still gives the row its status after the texts were exchanged', function () {
        $row = ($this->row)('a.txt');
        ($this->openRow)('a.txt');
        $this->texts->workspace->swapTexts($this->tab);
        $this->texts->loop->turns(4);
        expect($this->texts->workspace->openRow($this->folders, $row))->toBe($this->tab)
            ->and($this->tab->content->path(Side::LEFT))->toBe($this->texts->files->at('new/a.txt'));

        $this->texts->type($this->tab, Side::LEFT, 'x');
        ($this->save)(Side::LEFT);
        $this->texts->loop->turns(6);
        expect($row->contentResult)->toBe(ContentResult::IMPORTANT_DIFFERENCES)
            ->and($row->status)->toBe(Status::RIGHT_NEWER);
    });

    it('can still make the missing file of a row after the texts were exchanged', function () {
        $path = $this->texts->files->at('new/only.txt');
        ($this->openRow)('only.txt');
        $this->texts->workspace->swapTexts($this->tab);
        $this->texts->loop->turns(4);
        $text = $this->tab->content;
        expect($text->path(Side::LEFT))->toBe($path)
            ->and($text->editing->isReadOnly(Side::LEFT))->toBeFalse()
            ->and($text->notice)->toBeNull();

        $text->editing->copy(Side::RIGHT, array_keys($text->editing->comparison->rows()));
        ($this->save)(Side::LEFT);
        $this->texts->loop->turns(8);
        expect(file_get_contents($path))->toBe("alone\n")
            ->and(($this->row)('only.txt')->status)->toBe(Status::SAME);
    });

    it('asks where to save a side that has no place, with the name of the other side', function () {
        $this->texts->files->folder('old/sub');
        $this->texts->files->write("deep\n", 'old/sub/deep.txt');
        $this->tree->refresh();
        $this->texts->workspace->touch($this->folders);
        $this->texts->loop->turns(6);
        $this->tree->open(($this->row)('sub'));
        $this->texts->workspace->touch($this->folders);
        $this->texts->loop->turns(6);
        ($this->openRow)('deep.txt');
        expect($this->tab->content->path(Side::RIGHT))->toBe('');

        $this->texts->type($this->tab, Side::RIGHT, 'x');
        $this->questions->answers = [null];
        ($this->save)(Side::RIGHT);
        expect($this->questions->asked)->toBe(['path deep.txt'])
            ->and($this->tab->content->notice)->toBeNull()
            ->and($this->results)->toBe([false])
            ->and($this->tab->isChanged())->toBeTrue();

        $this->questions->answers = [$this->texts->files->at('new/deep.txt')];
        ($this->save)(Side::RIGHT);
        expect(file_get_contents($this->texts->files->at('new/deep.txt')))->toBe('x')
            ->and($this->tab->content->path(Side::RIGHT))->toBe($this->texts->files->at('new/deep.txt'))
            ->and($this->texts->workspace->rowOf($this->tab))->toBeNull();
    });
});
