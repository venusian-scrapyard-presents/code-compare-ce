<?php

namespace Tests\Fixtures;

use App\Workspace\Trash;

/**
 * A folder that stands in for the system's trash, so that a test can see what went there.
 */
class FolderTrash implements Trash
{
    public bool $isThere = true;

    /** Why it takes nothing, or null when it takes what it is given. */
    public ?string $refuses = null;

    /** @var list<string> The paths it was given, in their order. */
    public array $put = [];

    public function __construct(public readonly string $folder) {}

    public function isThere(): bool
    {
        return $this->isThere;
    }

    public function put(string $path): ?string
    {
        if (! is_null($this->refuses)) {
            return $this->refuses;
        }

        $this->put[] = $path;

        return rename($path, $this->folder.'/'.count($this->put).'-'.basename($path)) ? null : 'The trash did not take it.';
    }
}
