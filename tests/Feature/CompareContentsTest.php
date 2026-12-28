<?php

use App\Folders\ContentResult;
use App\Folders\Contents\Fallback;
use App\Folders\Contents\Method;
use App\Folders\Runs\Progress;
use App\Folders\Contents\Run;
use App\Folders\Contents\Summary;
use App\Folders\Listing;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Tree;
use App\Gigs\CompareContents;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\MemoryFolders;
use Voyager\Contracts\Console\Kernel;
use Voyager\Core\Bootstrap\HandleExceptions;
use Voyager\Vessel\ControlPanel;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $this->app->make(Kernel::class)->bootstrap();
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    $this->files->remove();
    HandleExceptions::flushState($this);
    ControlPanel::setInstance(null);
});

it('compares a tree of real files in worker threads while the loop turns', function () {
    $files = [
        'same.txt' => ["one\n", "one\n"],
        'src/endings.php' => ["a();\nb();\n", "a();\r\nb();\r\n"],
        'src/spaces.php' => ["  a();\n", "\ta();\n"],
        'src/code.php' => ["a();\n", "b();\n"],
        'src/deep/image.bin' => ["\x01\x02\x03\x04", "\x01\x02\x03\x05"],
        'src/deep/gone.txt' => ["one\n", "one\n"],
        'left-only.txt' => ["one\n", null],
    ];

    foreach (['left', 'right'] as $side => $base) {
        $this->files->folder("{$base}/src/deep");

        foreach ($files as $name => $contents) {
            if (! is_null($contents[$side])) {
                touch($this->files->write($contents[$side], "{$base}/{$name}"), 1000 + $side * 1000);
            }
        }
    }

    $pool = $this->app->get('thread-workers');
    $loop = $this->app->get('event-loop');
    $tree = new Tree($this->files->at('left'), $this->files->at('right'));
    $read = function () use ($tree) {
        foreach ($tree->nextReads() as $read) {
            foreach (Side::cases() as $side) {
                if (! is_null($path = $read->path($side))) {
                    $tree->arrive($read, $side, Listing::read($path, $tree->settings));
                }
            }
        }
    };
    $read();

    $summary = null;
    $fractions = [];
    $run = new Run($tree, Method::RULES, $pool, $loop, fn (mixed ...$pair) => new CompareContents(...$pair), $read)
        ->onChange(function (array $rows, Progress $progress) use (&$fractions) {
            $fractions[] = $progress->fraction();
        })
        ->onEnd(function (Summary $ended) use (&$summary) {
            $summary = $ended;
        });
    $selection = new Selection($tree);
    $selection->selectAll();
    $run->start($selection);

    while ($tree->isReading()) {
        $read();

        // This file is listed, and goes before the run comes to it.
        if (! $tree->isReading()) {
            unlink($this->files->at('right/src/deep/gone.txt'));
        }

        $run->foldersRead();
    }

    $giveUp = $loop->at(60, fn () => throw new RuntimeException('The run did not end.'));
    $loop->until(function () use (&$summary) {
        return ! is_null($summary);
    });
    $giveUp->cancel();

    $row = fn (string $name) => MemoryFolders::row($tree, $name);
    $found = array_map(fn (string $name) => $row($name)->contentResult, array_combine(array_keys($files), array_keys($files)));
    $sorted = $fractions;
    sort($sorted);

    expect($found)->toBe([
        'same.txt' => ContentResult::BINARY_SAME,
        'src/endings.php' => ContentResult::RULES_SAME,
        'src/spaces.php' => ContentResult::UNIMPORTANT_DIFFERENCES,
        'src/code.php' => ContentResult::IMPORTANT_DIFFERENCES,
        'src/deep/image.bin' => ContentResult::BINARY_DIFFERENT,
        'src/deep/gone.txt' => ContentResult::NOT_COMPARABLE,
        'left-only.txt' => ContentResult::NOT_COMPARED,
    ])
        ->and($row('same.txt')->status)->toBe(Status::SAME)
        ->and($row('src/endings.php')->status)->toBe(Status::SAME)
        ->and($row('src/code.php')->status)->toBe(Status::RIGHT_NEWER)
        ->and($run->outcome($row('src/deep/image.bin'))->fallback)->toBe(Fallback::NOT_TEXT)
        ->and($run->outcome($row('src/deep/gone.txt'))->problem)->toContain('does not exist')
        ->and($run->failures())->toBe([$row('src/deep/gone.txt')])
        ->and((string) $summary)->toStartWith('6 compared: 2 same, 1 unimportant, 2 different, 1 error in ')
        ->and($fractions)->toBe($sorted)
        ->and(array_last($fractions))->toBe(1.0)
        ->and($pool->workerCount())->toBeGreaterThan(0);

    $pool->shutDown();
    expect($pool->workerCount())->toBe(0);
});
