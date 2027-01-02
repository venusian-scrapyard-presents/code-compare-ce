<?php

namespace App\Gigs;

use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Has the desktop open files and folders, or show where they are, in a worker: its command can take a while.
 */
class OpenOutside implements ShouldPool
{
    /**
     * @param  non-empty-list<string>  $paths
     * @param  string|null  $app  The application to open them with, or null for the one the desktop has for them.
     * @param  bool  $shows  Show where they are and open none.
     */
    public function __construct(
        public readonly array $paths,
        public readonly ?string $app = null,
        public readonly bool $shows = false,
    ) {}

    /**
     * Run the gig inside a pool worker.
     *
     * @return string|null What the desktop said was wrong, or null when nothing was.
     */
    public function handle(): ?string
    {
        foreach ($this->commands(PHP_OS_FAMILY === 'Darwin') as $command) {
            if (! is_null($problem = $this->run($command))) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * The commands that do it, each as its words.
     *
     * @return list<list<string>>
     */
    public function commands(bool $isMac): array
    {
        if ($isMac) {
            return [['/usr/bin/open', ...($this->shows ? ['-R'] : []), ...(is_null($this->app) ? [] : ['-a', $this->app]), ...$this->paths]];
        }

        return match (true) {
            $this->shows => array_map(fn (string $folder) => ['xdg-open', $folder], array_values(array_unique(array_map(dirname(...), $this->paths)))),
            is_null($this->app) => array_map(fn (string $path) => ['xdg-open', $path], $this->paths),
            // Apart from the worker, which would otherwise wait for the application to be closed.
            default => [['setsid', '-f', $this->app, ...$this->paths]],
        };
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): ?string
    {
        $nowhere = ['file', '/dev/null', 'r+'];
        $process = @proc_open($command, [$nowhere, $nowhere, ['pipe', 'w']], $pipes);

        if ($process === false) {
            return "“{$command[0]}” could not be started.";
        }

        $message = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[2]);

        return proc_close($process) === 0 ? null : ($message === '' ? 'The desktop could not open it.' : $message);
    }
}
