<?php

use App\Gigs\AlignText;
use App\Gigs\ReadPair;
use App\Gigs\RecoverPair;
use App\Gigs\ReloadSide;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Text\Editing\Position;
use App\Text\Encoding;
use App\Text\Side;
use App\Workspace\EncodingChoice;
use App\Workspace\TextReader;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\GigPool;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->files = new ByteFiles;
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->loop = TurnedLoop::make();
    $this->questions = new AnsweredQuestions;
    $this->reader = new TextReader(
        $this->workspace,
        new GigPool($this->loop),
        $this->loop,
        fn ($source) => new ReadPair($source),
        fn ($lines) => new AlignText($lines),
        fn ($reload) => new ReloadSide($reload),
        fn ($source) => new RecoverPair($source),
    );
    $this->choice = new EncodingChoice($this->workspace, $this->questions);

    // Cut in the middle of a character, so it counts as UTF-8 and cannot be decoded as that.
    $this->path = $this->files->write("na\xC3\xAFve\ncaf\xC3", 'left.txt');
    $this->tab = $this->workspace->start(Session::text($this->path, $this->files->write("x\n", 'right.txt')));
    $this->reader->follow($this->tab);
    $this->loop->turns(3);
    $this->text = $this->tab->content;
    $this->document = fn (Side $side = Side::LEFT) => $this->text->editing->comparison->document($side);
    $this->choose = function (?Encoding $encoding, Side $side = Side::LEFT): void {
        $this->choice->choose($this->tab, $side, $encoding);
        $this->loop->turns(3);
    };
});

afterEach(function () {
    $this->files->remove();
    StoredApp::end($this);
});

it('lets a file be edited whose bytes were not what they were taken for', function () {
    expect(($this->document)()->isReadOnly())->toBeTrue()
        ->and($this->text->notice)->toContain('until its encoding is chosen above it');

    ($this->choose)(Encoding::WINDOWS_1252);
    expect(($this->document)()->isReadOnly())->toBeFalse()
        ->and(($this->document)()->encoding)->toBe(Encoding::WINDOWS_1252)
        ->and(($this->document)()->toBytes())->toBe(file_get_contents($this->path))
        ->and($this->choice->chosen($this->text, Side::LEFT))->toBe(Encoding::WINDOWS_1252)
        ->and($this->choice->chosen($this->text, Side::RIGHT))->toBeNull()
        ->and($this->text->notice)->toBe('“left.txt” is read as Western European (Windows-1252) now.')
        ->and($this->questions->asked)->toBe([]);
});

it('goes back to the encoding the bytes show', function () {
    ($this->choose)(Encoding::WINDOWS_1252);
    ($this->choose)(null);

    expect($this->choice->chosen($this->text, Side::LEFT))->toBeNull()
        ->and(($this->document)()->encoding)->toBe(Encoding::UTF_8);
});

it('asks before unsaved text goes, and keeps it unless told to read again', function () {
    ($this->choose)(Encoding::WINDOWS_1252);
    $this->text->editing->insert(Side::LEFT, Position::inLine(0), 'new ');
    $this->questions->answers = ['Keep Mine', 'Read Again'];

    ($this->choose)(Encoding::ISO_8859_1);
    expect($this->questions->asked)->toBe(['Read “left.txt” again as Western European (ISO-8859-1)?'])
        ->and($this->questions->questions[0]->loses)->toBe('Read Again')
        ->and(($this->document)()->line(0)->text)->toStartWith('new ');

    ($this->choose)(Encoding::ISO_8859_1);
    expect(($this->document)()->line(0)->text)->not->toStartWith('new ')
        ->and(($this->document)()->encoding)->toBe(Encoding::ISO_8859_1);
});

it('leaves the unsaved text of the other side alone', function () {
    $this->text->editing->insert(Side::RIGHT, Position::inLine(0), 'kept ');
    ($this->choose)(Encoding::WINDOWS_1252);

    expect(($this->document)(Side::RIGHT)->line(0)->text)->toBe('kept x')
        ->and($this->text->editing->isModified(Side::RIGHT))->toBeTrue()
        ->and($this->questions->asked)->toBe([]);
});

it('does nothing for the encoding a side has been given already', function () {
    $this->choice->choose($this->tab, Side::LEFT, null);

    expect($this->text->isBusy())->toBeFalse();
});

it('is not offered for a side with no file, nor while the texts are being worked on', function () {
    $new = $this->workspace->start(Session::text($this->path, $this->files->at('new.txt')))->content;
    expect($this->choice->isOffered($new, Side::LEFT))->toBeFalse();

    expect($this->choice->isOffered($this->text, Side::LEFT))->toBeTrue();
    $this->choice->choose($this->tab, Side::LEFT, Encoding::WINDOWS_1252);
    expect($this->text->isBusy())->toBeTrue()
        ->and($this->choice->isOffered($this->text, Side::LEFT))->toBeFalse();
});
