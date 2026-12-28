<?php

namespace Tests\Fixtures;

use App\Workspace\Clipboard;

/**
 * A clipboard of the test's own, so that the person's is left alone.
 */
class HeldClipboard implements Clipboard
{
    public ?string $text = null;

    /** Whether it takes what is written to it. */
    public bool $takes = true;

    /** How often it was read. */
    public int $reads = 0;

    public function write(string $text): bool
    {
        if ($this->takes) {
            $this->text = $text;
        }

        return $this->takes;
    }

    public function read(): ?string
    {
        $this->reads++;

        return $this->text;
    }
}
