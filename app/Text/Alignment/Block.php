<?php

namespace App\Text\Alignment;

/**
 * A stretch of consecutive rows of one kind. The blocks of an alignment, read in order, hold every
 * line of each side exactly once and in its file's order.
 */
readonly class Block
{
    /**
     * @param  int  $left  The first left line of the block. In a block of right lines only, the
     *                     left line the block stands before.
     * @param  int  $right  The same for the right side.
     * @param  int  $count  How many rows the block has.
     */
    public function __construct(
        public BlockKind $kind,
        public int $left,
        public int $right,
        public int $count,
    ) {}

    public static function paired(int $left, int $right, int $count): self
    {
        return new self(BlockKind::PAIRED, $left, $right, $count);
    }

    public static function leftOnly(int $left, int $right, int $count): self
    {
        return new self(BlockKind::LEFT_ONLY, $left, $right, $count);
    }

    public static function rightOnly(int $left, int $right, int $count): self
    {
        return new self(BlockKind::RIGHT_ONLY, $left, $right, $count);
    }

    /**
     * How many left lines the block takes.
     */
    public function leftCount(): int
    {
        return $this->kind === BlockKind::RIGHT_ONLY ? 0 : $this->count;
    }

    /**
     * How many right lines the block takes.
     */
    public function rightCount(): int
    {
        return $this->kind === BlockKind::LEFT_ONLY ? 0 : $this->count;
    }

    /**
     * The rows of the block as pairs of a left and a right line number, null where a side has a gap.
     *
     * @return list<array{int|null, int|null}>
     */
    public function rows(): array
    {
        $rows = [];

        for ($offset = 0; $offset < $this->count; $offset++) {
            $rows[] = match ($this->kind) {
                BlockKind::PAIRED => [$this->left + $offset, $this->right + $offset],
                BlockKind::LEFT_ONLY => [$this->left + $offset, null],
                BlockKind::RIGHT_ONLY => [null, $this->right + $offset],
            };
        }

        return $rows;
    }
}
