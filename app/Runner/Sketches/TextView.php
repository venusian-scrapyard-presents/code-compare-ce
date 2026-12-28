<?php

namespace App\Runner\Sketches;

use App\Window\CommandMenus;
use App\Sessions\Session;
use App\Workspace\Workspace;
use RuntimeException;
use Voyager\Contracts\Sketches\Attributes\Sketch as SketchName;
use Voyager\Core\Bootstrap\ProvisionDatabase;

/**
 * The text comparison on a workspace tab: two files given as arguments, or two made for it that show every
 * kind of row. With --large, two made for it with twenty thousand lines. It edits and saves as the app does:
 * the files it made are in a folder of its own, which goes when it ends, and files that were given are changed
 * only by a save.
 */
#[SketchName('text-view {left? : The file on the left} {right? : The file on the right} {--large : Make two files of twenty thousand lines}')]
class TextView extends ToolkitSketch
{
    protected string $description = 'Compare, edit and save two text files, given or made for it.';

    /** The folder the sketch made its own files in, to be removed. */
    private ?string $made = null;

    protected function view(): string
    {
        return 'views.sketches.text-view';
    }

    protected function title(): string
    {
        return 'Text view';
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

        app(Workspace::class)->start(Session::text(...$this->files()));

        // This sketch shows the commands too: in the menu bar, with their keys, and in the context menus.
        app(CommandMenus::class)->connect();
        parent::boot();
    }

    public function shutdown(): void
    {
        parent::shutdown();

        if (! is_null($this->made)) {
            array_map(unlink(...), glob("{$this->made}/*"));
            rmdir($this->made);
            $this->made = null;
        }
    }

    /**
     * @return array{string, string}
     */
    private function files(): array
    {
        [$left, $right] = [$this->argument('left'), $this->argument('right')];

        if (! is_null($left) && ! is_null($right)) {
            return [$this->full($left), $this->full($right)];
        }

        if (! is_null($left)) {
            throw new RuntimeException('Give two files, or none.');
        }

        $this->made = sys_get_temp_dir().'/text-view-'.bin2hex(random_bytes(4));
        mkdir($this->made, 0755, true);
        $texts = $this->option('large') ? $this->large() : $this->varied();
        $paths = ["{$this->made}/Orders.php", "{$this->made}/Orders (new).php"];
        array_map(file_put_contents(...), $paths, $texts);

        return $paths;
    }

    private function full(string $path): string
    {
        return str_starts_with($path, '/') ? $path : getcwd().'/'.$path;
    }

    /**
     * Two versions of a small source file with every kind of row, and of difference inside a line.
     *
     * @return array{string, string}
     */
    private function varied(): array
    {
        $same = fn (int $from, int $to) => implode('', array_map(
            fn (int $number) => "    public function method{$number}(): int\n    {\n        return {$number};\n    }\n\n",
            range($from, $to),
        ));
        $long = '    private string $query = \''.str_repeat('select * from orders where id = 1 and ', 8);

        // Each pair is what stands at one place of the left file and of the right one.
        $pairs = [
            ["<?php\n\nnamespace App;\n\n", "<?php\n\nnamespace App;\n\n"],
            ["/** Orders of one customer. */\nclass Orders\n{\n", "/** Orders of a customer. */\nclass Orders\n{\n"],
            ["\tprivate array \$lines = [];\n\n", "\tprivate array  \$lines = [];\n\n"],
            ["{$long}total > 10';\n\n", "{$long}total > 20';\n\n"],
            ["    private int \$count = 0;   \n\n", "    private int \$count = 0;\n\n"],
            [$same(1, 4), $same(1, 4)],
            ["    public function add(string \$name, int \$cents): void\n    {\n        \$this->lines[] = [\$name, \$cents];\n    }\n\n",
                "    public function add(string \$name, int \$cents, float \$tax = 0.0): void\n    {\n        \$this->lines[] = [\$name, (int) round(\$cents * (1 + \$tax))];\n    }\n\n"],
            [$same(5, 8), $same(5, 8)],
            ['', "    // Only on the right, with a blank line after it.\n    // It has two lines.\n\n"],
            [$same(9, 12), $same(9, 12)],
            ["    public function removed(): string\n    {\n        return 'Only on the left: héllo 世界';\n    }\n\n", ''],
            [$same(13, 20), $same(13, 20)],
            ["    // A bell \x07 and a tab\tin a line\n", "    // A bell \x07 and a tab\tin the line\n"],
            ["    // \$Total\n", "    // \$total\n"],
            ["}\n", "}\n\n"],
        ];

        return [implode('', array_column($pairs, 0)), implode('', array_column($pairs, 1))];
    }

    /**
     * Twenty thousand lines, with lines changed, added and taken out here and there.
     *
     * @return array{string, string}
     */
    private function large(): array
    {
        [$left, $right] = [[], []];

        for ($number = 1; count($left) < 20_000; $number++) {
            $line = str_repeat('    ', $number % 4)."\$value{$number} = \$this->compute({$number}, 'text of line {$number}');";
            $left[] = $line;

            match (true) {
                $number % 97 === 0 => $right[] = str_replace('compute', 'calculate', $line),
                $number % 211 === 0 => $right[] = "  {$line}",
                $number % 331 === 0 => null,
                $number % 1009 < 20 && $number > 1009 => null,
                $number % 411 === 0 => array_push($right, $line, "// Line {$number} is followed by this one."),
                default => $right[] = $line,
            };
        }

        return [implode("\n", $left)."\n", implode("\n", $right)."\n"];
    }
}
