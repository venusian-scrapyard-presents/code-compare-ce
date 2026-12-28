<?php

namespace App\Folders\Transfers;

/**
 * Copies one file or link with the system's own command, which keeps its times, its permissions and what
 * else the system has with a file, such as extended attributes and tags. PHP's own copy keeps none of it.
 */
class SystemCopy
{
    /**
     * Copy to a path where nothing is. After a failure a part of the copy may be there.
     *
     * @throws TransferFailed
     */
    public function copy(string $from, string $to, bool $isLink): void
    {
        $nowhere = ['file', '/dev/null', 'r+'];
        $command = [...$this->command($isLink), '--', $from, $to];
        $pipes = [];
        $process = Disk::do(function () use ($command, $nowhere, &$pipes) {
            return proc_open($command, [$nowhere, $nowhere, ['pipe', 'w']], $pipes);
        }, 'The system\'s copy command could not be started');
        $message = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        if (proc_close($process) !== 0) {
            throw TransferFailed::because('It could not be copied', $message);
        }
    }

    /**
     * On a Mac the command is named by its path, because another `cp` that is found first may not keep
     * extended attributes. A lock on the file is not copied there (`-N`): the copy could not be renamed.
     *
     * @return list<string>
     */
    private function command(bool $isLink): array
    {
        return PHP_OS_FAMILY === 'Darwin'
            ? ['/bin/cp', ...($isLink ? ['-R', '-P'] : []), '-p', '-N']
            : ['cp', '--preserve=all', '--no-dereference'];
    }
}
