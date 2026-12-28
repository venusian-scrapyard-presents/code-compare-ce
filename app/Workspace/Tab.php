<?php

namespace App\Workspace;

/**
 * One tab. It stays the same tab when home in it gives way to a comparison, and back.
 */
class Tab
{
    public function __construct(
        public readonly int $id,
        public private(set) Content $content,
    ) {}

    public function kind(): TabKind
    {
        return $this->content->kind();
    }

    public function title(): string
    {
        return $this->content->title();
    }

    /**
     * Whether it holds text that has not been saved.
     */
    public function isChanged(): bool
    {
        $editing = $this->content instanceof TextComparison ? $this->content->editing : null;

        return ! is_null($editing) && $editing->unsavedSides() !== [];
    }

    /**
     * Show something else. The workspace calls this, and stores and announces it.
     */
    public function show(Content $content): void
    {
        $this->content = $content;
    }
}
