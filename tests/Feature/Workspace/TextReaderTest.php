<?php

use App\Gigs\AlignText;
use App\Gigs\NobodyWaits;
use App\Gigs\ReadPair;
use App\Gigs\RecoverPair;
use App\Gigs\ReloadSide;
use App\Gigs\RowsOnTheWay;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Sessions\TextSettings;
use App\Text\Alignment\AlignmentMode;
use App\Text\Comparison;
use App\Text\ComparisonResult;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\PendingReload;
use App\Text\Editing\Position;
use App\Text\Recovery\RecoverySource;
use App\Text\RowRuns;
use App\Text\Saving\PairSource;
use App\Text\Saving\TextPair;
use App\Text\Settings;
use App\Text\Side;
use App\Workspace\Change;
use App\Workspace\Tab;
use App\Workspace\TextReader;
use App\Workspace\TextWork;
use App\Workspace\Workspace;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\ClockedLoop;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\GigPool;
use Tests\Fixtures\StoredApp;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->files = new ByteFiles;
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->loop = ClockedLoop::make();
    $this->pool = new GigPool($this->loop);
    $this->reader = new TextReader(
        $this->workspace,
        $this->pool,
        $this->loop,
        fn (PairSource $source, ?string $way) => new ReadPair($source, $way),
        fn (PendingAlignment $lines) => new AlignText($lines),
        fn (PendingReload $reload) => new ReloadSide($reload),
        fn (RecoverySource $source) => new RecoverPair($source),
    );
    $this->left = $this->files->write("a\nb\nc\nd\ne\nf\n", 'left.txt');
    $this->right = $this->files->write("a\nb\nc\nd\ne\nF\n", 'right.txt');
    $this->open = fn (?string $left = null, ?string $right = null, TextSettings $settings = new TextSettings): Tab => $this->workspace->start(
        Session::text($left ?? $this->left, $right ?? $this->right, $settings),
    );
    $this->follow = function (Tab $tab): Tab {
        $this->reader->follow($tab);
        $this->loop->turns(3);

        return $tab;
    };
});

afterEach(function () {
    $this->files->remove();
    StoredApp::end($this);
});

it('reads nothing for a tab until a view shows it', function () {
    $tab = ($this->open)();
    $this->workspace->touch($tab);

    expect($this->pool->gigs)->toBe([])
        ->and($tab->content->wanted)->toBe(TextWork::READ);
});

it('reads and compares the pair in a worker, and says so when it begins and when it is done', function () {
    $this->pool->holds = true;
    $tab = ($this->open)();
    $told = [];
    $this->workspace->onChange(function (Change $change, Tab $tab) use (&$told): void {
        $told[] = $tab->content->doing;
    });
    $this->reader->follow($tab);
    expect($tab->content->doing)->toBe(TextWork::READ)
        ->and($tab->content->editing)->toBeNull()
        ->and($told)->toBe([TextWork::READ]);

    $this->pool->release();
    $this->loop->turns(3);
    expect($tab->content->doing)->toBeNull()
        ->and($tab->content->editing->comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES)
        ->and($tab->content->seconds)->toBeFloat()
        ->and($tab->content->sections)->toBe([1, 0])
        ->and($told)->toBe([TextWork::READ, null]);
});

/**
 * What a worker tells while it aligns: first the pair with no row in it, then rows.
 */
function tellOfRows(ReadPair $gig): Closure
{
    $pair = $gig->source->read();
    $tell = RowsOnTheWay::teller($gig->way);

    return function (int $from, int $to) use ($pair, $tell): void {
        $comparison = $pair->comparison;
        $rows = new RowRuns;

        foreach ($comparison->runs()->runs($from, $to - $from) as [, $count, $left, $right, $result]) {
            $rows->add($left, $right, $result, $count);
        }

        $tell($from > 0 ? null : new TextPair(new Comparison($comparison->left, $comparison->right, $comparison->settings), $pair->left, $pair->right), $rows);
    };
}

it('shows rows while the others are still being found, and then goes on with all of them', function () {
    $this->pool->holds = true;
    $tab = ($this->follow)(($this->open)());
    $tell = tellOfRows($this->pool->gigs[0]);
    $tell(0, 3);
    $this->loop->advance(0.2);

    expect($tab->content->doing)->toBe(TextWork::READ)
        ->and($tab->content->editing->comparison)->toHaveCount(3)
        ->and($tab->content->rows)->toHaveCount(3)
        ->and($tab->content->selection->row)->toBe(0);

    // The first difference is gone to when it comes.
    $tell(3, 6);
    $this->loop->advance(0.2);
    expect($tab->content->editing->comparison)->toHaveCount(6)->and($tab->content->selection->row)->toBe(5);

    $this->pool->release();
    $this->loop->turns(3);
    expect($tab->content->doing)->toBeNull()
        ->and($tab->content->editing->isGrowing)->toBeFalse()
        ->and($tab->content->editing->comparison)->toHaveCount(7)
        ->and($tab->content->selection->row)->toBe(5);
});

it('leaves the user where they have gone while rows come', function () {
    $this->pool->holds = true;
    $tab = ($this->follow)(($this->open)());
    $tell = tellOfRows($this->pool->gigs[0]);
    $tell(0, 3);
    $this->loop->advance(0.2);
    $tab->content->selection->place(Side::RIGHT, 1, 1);
    $tell(3, 6);
    $this->loop->advance(0.2);
    $this->pool->release();
    $this->loop->turns(3);

    expect([$tab->content->selection->side, $tab->content->selection->row, $tab->content->selection->offset])->toBe([Side::RIGHT, 1, 1]);
});

it('does what is asked of a text that is still being compared once it is done', function () {
    $this->pool->holds = true;
    $tab = ($this->follow)(($this->open)());
    tellOfRows($this->pool->gigs[0])(0, 3);
    $this->loop->advance(0.2);

    expect(fn () => $tab->content->editing->insert(Side::LEFT, Position::inLine(0), 'x'))->toThrow(LogicException::class);
    $tab->content->whenFree(fn () => $tab->content->editing->insert(Side::LEFT, Position::inLine(0), 'x'));
    expect($tab->content->text(Side::LEFT, 0))->toBe('a');

    $this->pool->release();
    $this->loop->turns(3);
    expect($tab->content->text(Side::LEFT, 0))->toBe('xa');
});

it('tells the worker that nobody waits once the tab is closed', function () {
    $this->pool->holds = true;
    $tab = ($this->follow)(($this->open)());
    $tell = tellOfRows($this->pool->gigs[0]);
    $tell(0, 3);
    $this->workspace->close($tab);

    expect(fn () => $tell(3, 6))->toThrow(NobodyWaits::class);
});

it('lets go of rows that were shown when the others cannot be found', function () {
    $this->pool->holds = true;
    $tab = ($this->follow)(($this->open)());
    tellOfRows($this->pool->gigs[0])(0, 3);
    $this->loop->advance(0.2);
    $this->pool->isBroken = true;
    $this->pool->release();
    $this->loop->turns(3);

    expect($tab->content->editing)->toBeNull()
        ->and($tab->content->rows)->toBeNull()
        ->and($tab->content->doing)->toBeNull()
        ->and($tab->content->notice)->toContain('The worker died.');
});

it('compares with the settings of the session', function () {
    $settings = new Settings(alignment: AlignmentMode::MYERS);
    $tab = ($this->follow)(($this->open)(settings: new TextSettings($settings)));

    expect($tab->content->editing->comparison->settings)->toEqual($settings);
});

it('begins at the first difference', function () {
    $tab = ($this->follow)(($this->open)());

    expect($tab->content->selection->row)->toBe(5)
        ->and($tab->content->selection->isEmpty())->toBeTrue();

    $same = ($this->follow)(($this->open)(right: $this->left));
    expect($same->content->selection->row)->toBe(0);
});

it('shows a file alone when there is none on the other side', function () {
    $tab = ($this->follow)(($this->open)(right: ''));

    expect($tab->content->editing->comparison->row(0)->right)->toBeNull();

    $none = $this->workspace->start(Session::text('', ''));
    ($this->follow)($none);
    expect($none->content->wanted)->toBeNull()
        ->and($this->pool->gigs)->toHaveCount(1);
});

it('says for a side why its file could not be read', function () {
    $tab = ($this->follow)(($this->open)(right: $this->files->at('nowhere')));

    expect($tab->content->editing)->toBeNull()
        ->and($tab->content->doing)->toBeNull()
        ->and($tab->content->error(Side::LEFT))->toBeNull()
        ->and($tab->content->error(Side::RIGHT))->toContain('does not exist');
});

it('warns of a file with damaged bytes, and of a binary one', function () {
    $damaged = $this->files->write("one\ntwo \xF8\x88\x80\x80\x80\n", 'damaged.txt');
    $binary = $this->files->write(str_repeat("a\x01\x02\n", 50), 'data.bin');
    $notice = ($this->follow)(($this->open)($damaged, $binary))->content->notice;

    expect($notice)->toContain('damaged.txt holds bytes that are not')
        ->toContain('on line 2')
        ->toContain('data.bin looks like a binary file');
});

it('says that a worker failed', function () {
    $this->pool->isBroken = true;
    $tab = ($this->follow)(($this->open)());

    expect($tab->content->notice)->toBe('The files could not be compared: The worker died.')
        ->and($tab->content->doing)->toBeNull();
});

it('reads the files again when it is asked to, and keeps the caret where it was', function () {
    $tab = ($this->follow)(($this->open)());
    $tab->content->selection->place(Side::RIGHT, 3, 1);
    $editing = $tab->content->editing;
    $this->files->write("a\nb\nc\nd\ne\nf\n", 'right.txt');

    $tab->content->ask(TextWork::READ);
    $this->workspace->touch($tab);
    $this->loop->turns(3);

    expect($tab->content->editing)->toBe($editing)
        ->and($editing->comparison->result())->toBe(ComparisonResult::SAME)
        ->and($tab->content->sections)->toBe([0, 0])
        ->and([$tab->content->selection->side, $tab->content->selection->row, $tab->content->selection->offset])->toBe([Side::RIGHT, 3, 1]);
});

it('leaves everything as it is when a file cannot be read again', function () {
    $tab = ($this->follow)(($this->open)());
    unlink($this->right);
    $tab->content->ask(TextWork::READ);
    $this->workspace->touch($tab);
    $this->loop->turns(3);

    expect($tab->content->editing->comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES)
        ->and($tab->content->notice)->toContain('does not exist')
        ->and($tab->content->error(Side::RIGHT))->toBeNull();
});

it('aligns the texts again as they are, and the caret stays on its line', function () {
    $tab = $this->workspace->start(Session::text($this->left, $this->right));
    $tab->content->load(EditedPairs::aligned(['a|~', 'b|~', '~|a', '~|b', 'c|c']));
    $tab->content->selection->place(Side::RIGHT, 3, 1);
    $tab->content->ask(TextWork::RECOMPARE);
    ($this->follow)($tab);

    expect(EditedPairs::rows($tab->content->editing))->toBe(['a|a', 'b|b', 'c|c'])
        ->and($tab->content->selection->row)->toBe(1)
        ->and($tab->content->selection->offset)->toBe(1);
});

it('drops an alignment when the text was changed meanwhile, and says so', function () {
    $tab = ($this->follow)(($this->open)());
    $this->pool->holds = true;
    $tab->content->ask(TextWork::RECOMPARE);
    $this->workspace->touch($tab);
    $tab->content->editing->insert(Side::LEFT, Position::inLine(0), 'x');
    $this->pool->release();
    $this->loop->turns(3);

    expect($tab->content->notice)->toContain('changed meanwhile')
        ->and($tab->content->doing)->toBeNull();
});

it('begins again when a file is changed for another, and drops what still comes for the old one', function () {
    $this->pool->holds = true;
    $tab = ($this->open)();
    $this->reader->follow($tab);
    $old = $tab->content;
    $this->workspace->changeSession($tab, Session::text($this->left, $this->left));
    $this->pool->release();
    $this->loop->turns(3);

    expect($old->editing)->toBeNull()
        ->and($tab->content->editing->comparison->result())->toBe(ComparisonResult::SAME);
});

it('does nothing more for a tab that was closed', function () {
    $this->pool->holds = true;
    $tab = ($this->open)();
    $this->reader->follow($tab);
    $this->workspace->close($tab);
    $this->pool->release();
    $this->loop->turns(3);

    expect($tab->content->editing)->toBeNull();
});

it('keeps what was typed while the files were read again, and says that they were not', function (TextWork $work, string $notice) {
    $tab = ($this->follow)(($this->open)());
    $this->pool->holds = true;
    $tab->content->ask($work);
    $this->workspace->touch($tab);
    $tab->content->editing->insert(Side::LEFT, Position::inLine(0), 'mine ');
    $this->pool->release();
    $this->loop->turns(3);

    expect($tab->content->notice)->toBe($notice)
        ->and($tab->content->editing->comparison->left->line(0)->text)->toBe('mine a')
        ->and($tab->content->doing)->toBeNull();
})->with([
    'both' => [TextWork::READ, 'The files were not read again, because the text was changed meanwhile.'],
    'one' => [TextWork::RELOAD_LEFT, '“left.txt” was not read again, because the text was changed meanwhile.'],
]);

it('keeps the text of a side whose file is gone when it is to be read again, and says so', function () {
    $tab = ($this->follow)(($this->open)());
    unlink($this->left);
    $tab->content->ask(TextWork::RELOAD_LEFT);
    $this->workspace->touch($tab);
    $this->loop->turns(3);

    expect($tab->content->notice)->toContain('does not exist')
        ->and($tab->content->editing->comparison->left->line(0)->text)->toBe('a');
});

it('says so when no worker can be given the files', function () {
    $pool = Mockery::mock(WorkerPool::class);
    $pool->shouldReceive('submit')->andThrow(new RuntimeException('There are no workers.'));
    $reader = new TextReader(
        $this->workspace, $pool, $this->loop,
        fn (PairSource $source) => new ReadPair($source), fn (PendingAlignment $lines) => new AlignText($lines),
        fn (PendingReload $reload) => new ReloadSide($reload), fn (RecoverySource $source) => new RecoverPair($source),
    );
    $reader->follow($tab = ($this->open)());
    $this->loop->turns(3);

    expect($tab->content->notice)->toBe('The files could not be compared: There are no workers.')
        ->and($tab->content->doing)->toBeNull();
});
