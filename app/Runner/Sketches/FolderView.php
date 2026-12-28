<?php

namespace App\Runner\Sketches;

use App\Commands\Registry;
use App\Folders\Tree;
use App\Window\CommandMenus;
use App\Sessions\Session;
use App\Workspace\Workspace;
use RuntimeException;
use Voyager\Contracts\Sketches\Attributes\Sketch as SketchName;
use Voyager\Core\Bootstrap\ProvisionDatabase;

/**
 * The folder comparison on a workspace tab: two folders given as arguments, or two made for it that show
 * every status. With --large, two made for it with fifty thousand rows, all open.
 */
#[SketchName('folder-view {left? : The folder on the left} {right? : The folder on the right} {--large : Make two folders of fifty thousand rows}')]
class FolderView extends ToolkitSketch
{
    protected string $description = 'Show the comparison of two folders, given or made for it.';

    /** The folder the sketch made its own folders in, to be removed. */
    private ?string $made = null;

    protected function view(): string
    {
        return 'views.sketches.folder-view';
    }

    protected function title(): string
    {
        return 'Folder view';
    }

    protected function size(): array
    {
        return [1180, 720];
    }

    public function boot(): void
    {
        // What the sketch opens is not remembered with the sessions of the app.
        config([
            'database.default' => 'sketch',
            'database.connections.sketch' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        app(ProvisionDatabase::class)->bootstrap(app());

        [$left, $right] = $this->folders();
        app(Workspace::class)->start(Session::folders($left, $right));

        // This sketch shows the commands too: in the menu bar, with their keys, and in the rows' menu.
        app(CommandMenus::class)->connect();
        parent::boot();

        if ($this->option('large')) {
            $this->openAllOnceBegun();
        }
    }

    public function shutdown(): void
    {
        parent::shutdown();

        if (! is_null($this->made)) {
            $this->remove($this->made);
            $this->made = null;
        }
    }

    /**
     * @return array{string, string}
     */
    private function folders(): array
    {
        [$left, $right] = [$this->argument('left'), $this->argument('right')];

        if (! is_null($left) && ! is_null($right)) {
            return [$this->full($left), $this->full($right)];
        }

        if (! is_null($left)) {
            throw new RuntimeException('Give two folders, or none.');
        }

        $this->made = sys_get_temp_dir().'/folder-view-'.bin2hex(random_bytes(4));
        mkdir($this->made, 0755, true);
        $this->option('large') ? $this->makeLarge() : $this->makeVaried();

        return [$this->made.'/left', $this->made.'/right'];
    }

    private function full(string $path): string
    {
        return str_starts_with($path, '/') ? $path : getcwd().'/'.$path;
    }

    /**
     * Two small trees with every status, some links and a folder that cannot be opened.
     */
    private function makeVaried(): void
    {
        $now = time();

        // Each file: its contents and age in days on the left, then on the right. Null where it is not.
        foreach ([
            'app/Http/Controller.php' => [['<?php // same', 9], ['<?php // same', 9]],
            'app/Http/Kernel.php' => [['<?php // edited here', 1], ['<?php // edited', 9]],
            'app/Http/Middleware/Authenticate.php' => [['<?php // same', 9], ['<?php // same', 9]],
            'app/Http/Middleware/Throttle.php' => [['<?php // before', 9], ['<?php // edited there', 2]],
            'app/Models/Order.php' => [['<?php // a long line', 5], ['<?php // short', 5]],
            'app/Models/User.php' => [['<?php // same', 9], ['<?php // same', 9]],
            'config/app.php' => [['<?php return [];', 20], ['<?php return [];', 20]],
            'config/database.php' => [['<?php return [];', 20], ['<?php return [];', 20]],
            'notes/ideas.md' => [['- one', 3], null],
            'notes/old/2019.md' => [['- two', 900], null],
            'public/build/manifest.json' => [null, ['{"app.js": "app-7f3a.js"}', 1]],
            'tests/OrderTest.php' => [['<?php // only here', 4], null],
            'tests/UserTest.php' => [null, ['<?php // only there', 4]],
            'tests/file2.txt' => [['two', 9], ['two', 9]],
            'tests/file10.txt' => [['ten', 9], ['ten', 9]],
            'composer.json' => [[str_repeat('{"require": {}}', 90), 1], [str_repeat('{"require": {}}', 84), 8]],
            'composer.lock' => [[str_repeat('lock', 40000), 8], [str_repeat('lock!', 40000), 1]],
            'README.md' => [['# Read me', 30], ['# Read me', 30]],
            'a-file-whose-name-is-far-too-long-for-the-column-it-is-shown-in-and-so-is-cut-off-before-its-end.txt' => [['x', 5], ['y', 5]],
            'different.txt' => [['one', 5], ['three', 5]],
            'only-left.txt' => [['left', 2], null],
            'only-right.txt' => [null, ['right', 2]],
        ] as $name => $sides) {
            foreach (['left', 'right'] as $index => $base) {
                if (! is_null($sides[$index])) {
                    [$contents, $age] = $sides[$index];
                    $this->write("{$base}/{$name}", $contents, $now - $age * 86400);
                }
            }
        }

        foreach (['left', 'right'] as $base) {
            mkdir("{$this->made}/{$base}/empty");
            symlink('README.md', "{$this->made}/{$base}/link.md");
            mkdir("{$this->made}/{$base}/private");
        }

        chmod("{$this->made}/right/private", 0);
    }

    /**
     * 500 folders of 99 files, the same names on both sides, with a difference here and there.
     */
    private function makeLarge(): void
    {
        $time = time() - 86400;

        for ($outer = 1; $outer <= 20; $outer++) {
            for ($inner = 1; $inner <= 25; $inner++) {
                for ($file = 1; $file <= 99; $file++) {
                    $name = "group{$outer}/package{$inner}/SomeSourceFile{$file}.php";
                    $this->write("left/{$name}", '<?php', $time);
                    $this->write("right/{$name}", $file % 10 === 0 ? '<?php //' : '<?php', $time + ($file % 15 === 0 ? 3600 : 0));
                }
            }
        }
    }

    private function write(string $name, string $contents, int $modified): void
    {
        $path = "{$this->made}/{$name}";

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $contents);
        touch($path, $modified);
    }

    /**
     * Open every folder as it arrives. The base folders are read first, by the view.
     */
    private function openAllOnceBegun(): void
    {
        $workspace = app(Workspace::class);
        $stop = $workspace->onChange(function () use ($workspace, &$stop): void {
            $tree = $workspace->active->content->tree ?? null;

            if ($tree instanceof Tree && $tree->root->isRead) {
                $stop();
                app(Registry::class)->run('folders.expand-all');
            }
        });
    }

    private function remove(string $path): void
    {
        if (is_link($path) || ! is_dir($path)) {
            unlink($path);

            return;
        }

        chmod($path, 0755);

        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            $this->remove("{$path}/{$name}");
        }

        rmdir($path);
    }
}
