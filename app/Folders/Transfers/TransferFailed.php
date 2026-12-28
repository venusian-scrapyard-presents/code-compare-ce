<?php

namespace App\Folders\Transfers;

use RuntimeException;

/**
 * One file or folder could not be copied or moved. The message is the sentence to show beside its path.
 */
class TransferFailed extends RuntimeException
{
    /**
     * A failure with the system's reason, which is what comes last in its message.
     */
    public static function because(string $what, ?string $message): self
    {
        $message = trim((string) $message);
        $colon = strrpos($message, ': ');
        $reason = rtrim($colon === false ? $message : substr($message, $colon + 2), ". \n");

        return new self($reason === '' ? "{$what}." : "{$what}: {$reason}.");
    }
}
