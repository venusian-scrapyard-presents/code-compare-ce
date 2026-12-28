<?php

namespace App\Workspace;

/**
 * The system's trash, from which the person can bring a file back.
 */
interface Trash
{
    /**
     * Whether anything can be put in it here.
     */
    public function isThere(): bool;

    /**
     * Put a file, a link or a folder with what is in it in the trash. The reason is returned when it could
     * not be, and null when it is there now.
     */
    public function put(string $path): ?string;
}
