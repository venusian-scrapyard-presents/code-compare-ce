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

    /** @var WeakMap<Line, true> The lines as read that the last save no longer had. */
    private WeakMap $leftOut;

    /**
     * @param  list<Line>  $read  The lines as they are in the file.
     */
    public function __construct(
        private readonly array $read,
    ) {
        $this->made = new WeakMap;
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
     * @param  array<int, Line>  $lines
     * @return array<int, EditState>
     */
    public function among(array $lines): array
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
     * The file now holds these lines and no others.
     *
     * @param  list<Line>  $lines
     */
    public function saved(array $lines): void
    {
        $this->written = new WeakMap;
        $this->leftOut = new WeakMap;
        $present = [];

        foreach ($lines as $line) {
            $present[spl_object_id($line)] = true;

            if (isset($this->made[$line])) {
                $this->written[$line] = true;
            }
        }

        foreach ($this->read as $line) {
            if (! isset($present[spl_object_id($line)])) {
                $this->leftOut[$line] = true;
            }
        }
    }
}
