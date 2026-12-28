<?php

namespace App\Folders\Contents;

/**
 * Where a run stands.
 */
enum RunState
{
    case NOT_STARTED;

    /** Waiting for selected folders to be read, so that every pair is known. */
    case READING;

    case COMPARING;
    case FINISHED;
    case CANCELLED;

    public function isOver(): bool
    {
        return $this === self::FINISHED || $this === self::CANCELLED;
    }
}
