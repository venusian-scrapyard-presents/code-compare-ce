<?php

namespace Tests\Fixtures;

use App\Gigs\AlignText;
use App\Gigs\ReadFolder;
use App\Gigs\ReadPair;
use App\Gigs\RecoverPair;
use App\Gigs\ReloadSide;
use App\Folders\Settings;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\PendingReload;
use App\Text\Editing\Position;
use App\Text\Recovery\RecoverySource;
use App\Text\Saving\PairSource;
use App\Text\Side;
use App\Workspace\DiskCheck;
use App\Workspace\FolderReader;
use App\Workspace\Leaving;
use App\Workspace\SavedRows;
use App\Workspace\Tab;
use App\Workspace\TextReader;
use App\Workspace\TextSaver;
use App\Workspace\UnsavedText;
use App\Workspace\Workspace;

/**
 * A workspace whose tabs read real files in a temporary folder, with a user that answers what the test
 * says and a loop that turns when the test does. It needs an app with a database.
 */
class OpenTexts
{
    public readonly Workspace $workspace;

    public readonly AnsweredQuestions $questions;

    public readonly ByteFiles $files;

    public readonly TurnedLoop $loop;

    public readonly GigPool $pool;

    public readonly TextReader $texts;

    public readonly FolderReader $folders;

    public readonly TextSaver $saver;

    public readonly UnsavedText $unsaved;

    public readonly Leaving $leaving;

    public readonly DiskCheck $check;

    public function __construct(?TurnedLoop $loop = null)
    {
        $this->workspace = new Workspace(new Sessions, new AppSettings);
        $this->questions = new AnsweredQuestions;
        $this->files = new ByteFiles;
        $this->loop = $loop ?? TurnedLoop::make();
        $this->pool = new GigPool($this->loop);
        $this->texts = new TextReader(
            $this->workspace, $this->pool, $this->loop,
            fn (PairSource $source) => new ReadPair($source),
            fn (PendingAlignment $lines) => new AlignText($lines),
            fn (PendingReload $reload) => new ReloadSide($reload),
            fn (RecoverySource $source) => new RecoverPair($source),
        );
        $this->folders = new FolderReader(
            $this->workspace, $this->pool, $this->loop,
            fn (string $path, Settings $settings) => new ReadFolder($path, $settings),
            tellEvery: 0.0,
        );
        $this->saver = new TextSaver($this->workspace, $this->questions, new SavedRows($this->workspace));
        $this->unsaved = new UnsavedText($this->workspace, $this->questions, $this->saver);
        $this->leaving = new Leaving($this->workspace, $this->questions, $this->unsaved);
        $this->check = new DiskCheck($this->workspace, $this->questions, $this->loop);
    }

    /**
     * Write two files and open them in a tab, read and compared.
     */
    public function open(string $left, string $right, string $name = 'file.txt'): Tab
    {
        $this->files->folder('left');
        $this->files->folder('right');

        return $this->read($this->workspace->start(Session::text(
            $this->files->write($left, "left/{$name}"),
            $this->files->write($right, "right/{$name}"),
        )));
    }

    public function read(Tab $tab): Tab
    {
        $this->texts->follow($tab);
        $this->loop->turns(4);

        return $tab;
    }

    /**
     * Type something at the start of a side, as an edit from the view would leave it.
     */
    public function type(Tab $tab, Side $side, string $typed): void
    {
        $rows = count($tab->content->editing->comparison);
        $tab->content->editing->insert($side, Position::inLine(0), $typed);
        $tab->content->edited($rows);
        $this->workspace->touch($tab);
    }

    /**
     * Have another program write a file, at another time than it was written before.
     */
    public function writeElsewhere(Tab $tab, Side $side, string $bytes): void
    {
        $path = $tab->content->path($side);
        file_put_contents($path, $bytes);
        touch($path, time() + 100 + strlen($bytes));
        clearstatcache();
    }

    public function onDisk(Tab $tab, Side $side): string
    {
        return file_get_contents($tab->content->path($side));
    }
}
