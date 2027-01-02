<?php

namespace App\Text\Editing;

use App\Text\Line;
use WeakMap;

/**
 * Which lines of a side were edited, and which of those are in its file.
 *
 * It goes by the line objects themselves. An edit puts new objects in, and an undo puts the old
 * ones back, so a line that returns brings its state with it and nothing has to be moved along
 * when lines above it come and go.
 */
class LineMarks
{
    /** @var WeakMap<Line, true> The lines edits made. */
    private WeakMap $made;

    /** @var WeakMap<Line, true> Of those, the ones the last save wrote. */
    private WeakMap $written;

    /** @var WeakMap<Line, true> The lines as read that an edit took out. Only the history may bring them back. */
    private WeakMap $taken;

    /** @var WeakMap<Line, true> Of those, the ones the last save no longer had. */
    private WeakMap $leftOut;

    public function __construct()
    {
        $this->made = new WeakMap;
        $this->taken = new WeakMap;
        $this->written = new WeakMap;
        $this->leftOut = new WeakMap;
    }

    public function of(Line $line): EditState
    {
        if (isset($this->made[$line])) {
            return isset($this->written[$line]) ? EditState::SAVED : EditState::EDITED;
        }

        return isset($this->leftOut[$line]) ? EditState::EDITED : EditState::UNCHANGED;
    }

    /**
     * Those of some lines that are not unchanged, each with its state, by the keys they are given with.
     *
     * @param  iterable<int, Line>  $lines
     * @return array<int, EditState>
     */
    public function among(iterable $lines): array
    {
        if ($this->isClean()) {
            return [];
        }

        $states = [];

        foreach ($lines as $key => $line) {
            if (isset($this->made[$line]) || isset($this->leftOut[$line])) {
                $states[$key] = $this->of($line);
            }
        }

        return $states;
    }

    /**
     * Whether every line is unchanged. It can say no although one that was edited is gone again.
     */
    public function isClean(): bool
    {
        return count($this->made) === 0 && count($this->leftOut) === 0;
    }

    /**
     * An edit made these lines.
     *
     * @param  iterable<Line>  $lines
     */
    public function made(iterable $lines): void
    {
        foreach ($lines as $line) {
            $this->made[$line] = true;
        }
    }

    /**
     * An edit took these lines out.
     *
     * @param  iterable<Line>  $lines
     */
    public function taken(iterable $lines): void
    {
        foreach ($lines as $line) {
            if (! isset($this->made[$line])) {
                $this->taken[$line] = true;
            }
        }
    }

    /**
     * The file now holds the lines of a document and no others. Those as read that no edit took out are in it.
     *
     * @param  iterable<Line>  $putIn  The lines of it that edits put in, or put back.
     */
    public function saved(iterable $putIn): void
    {
        $this->written = new WeakMap;
        $this->leftOut = new WeakMap;
        $present = new WeakMap;

        foreach ($putIn as $line) {
            $present[$line] = true;

            if (isset($this->made[$line])) {
                $this->written[$line] = true;
            }
        }

        foreach ($this->taken as $line => $_) {
            if (! isset($present[$line])) {
                $this->leftOut[$line] = true;
            }
        }
    }
}
