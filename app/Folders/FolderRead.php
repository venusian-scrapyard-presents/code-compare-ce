<?php

namespace App\Folders;

/**
 * A folder the tree wants read: the path to list on each side where the folder exists.
 */
readonly class FolderRead
{
    public function __construct(
        public int $id,
        public int $row,
        public ?string $left,
        public ?string $right,
    ) {}

    public function path(Side $side): ?string
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }
}
