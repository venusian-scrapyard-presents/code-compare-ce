<?php

namespace App\Folders\Transfers;

/**
 * What is done with the files of one side: they are put on the other side, and stay or go.
 */
enum Action
{
    case COPY;

    /** Each file is taken away once its copy has been checked. */
    case MOVE;

    /**
     * The word for it on a button.
     */
    public function title(): string
    {
        return $this === self::COPY ? 'Copy' : 'Move';
    }

    public function verb(): string
    {
        return $this === self::COPY ? 'copy' : 'move';
    }

    public function past(): string
    {
        return $this === self::COPY ? 'copied' : 'moved';
    }
}
