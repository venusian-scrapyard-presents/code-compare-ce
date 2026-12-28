<?php

namespace App\Folders;

/**
 * What one row holds: a left entry, a right entry, or both. Two entries are always of one kind.
 */
readonly class Pair
{
    public function __construct(
        public ?Entry $left,
        public ?Entry $right,
        public PairedBy $by = PairedBy::NAME,
    ) {}

    public function entry(Side $side): ?Entry
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    public function kind(): EntryKind
    {
        return ($this->left ?? $this->right)->kind;
    }

    /**
     * The side that has the only entry, or null when both sides have one.
     */
    public function onlySide(): ?Side
    {
        return match (true) {
            is_null($this->right) => Side::LEFT,
            is_null($this->left) => Side::RIGHT,
            default => null,
        };
    }

    public function equals(self $other): bool
    {
        return $this->by === $other->by
            && (is_null($this->left) ? is_null($other->left) : $this->left->equals($other->left))
            && (is_null($this->right) ? is_null($other->right) : $this->right->equals($other->right));
    }
}
