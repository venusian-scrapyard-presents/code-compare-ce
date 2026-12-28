<?php

namespace App\Text\Editing;

use InvalidArgumentException;

/**
 * What the editor does for the person typing, and how it measures indentation. A character takes
 * one column, and a tab goes to the next multiple of the tab stop.
 */
readonly class EditingAids
{
    /**
     * @param  bool  $autoIndent  Starts a new line with the leading whitespace of the line above.
     * @param  bool  $backspaceUnindents  Makes backspace right after the leading whitespace go back
     *                                    to the indentation of a line above that has less.
     * @param  bool  $tabInsertsSpaces  Puts in spaces to the next tab stop instead of a tab.
     * @param  int  $tabStop  How many columns a level of indentation has, from 1 to 50.
     */
    public function __construct(
        public bool $autoIndent = true,
        public bool $backspaceUnindents = true,
        public bool $tabInsertsSpaces = false,
        public int $tabStop = 8,
    ) {
        if ($tabStop < 1 || $tabStop > 50) {
            throw new InvalidArgumentException("The tab stop is from 1 to 50 columns, not {$tabStop}.");
        }
    }

    /**
     * The spaces and tabs a line starts with.
     */
    public static function leadingWhitespace(string $text): string
    {
        return substr($text, 0, strspn($text, " \t"));
    }

    /**
     * The column reached at the end of some text that starts a line.
     */
    public function column(string $text): int
    {
        $column = 0;

        foreach (explode("\t", $text) as $index => $piece) {
            if ($index > 0) {
                $column += $this->tabStop - $column % $this->tabStop;
            }

            $column += mb_strlen($piece, 'UTF-8');
        }

        return $column;
    }

    /**
     * What the tab key puts in after some text that starts a line.
     */
    public function tab(string $before = ''): string
    {
        return $this->tabInsertsSpaces
            ? str_repeat(' ', $this->tabStop - $this->column($before) % $this->tabStop)
            : "\t";
    }

    /**
     * A line without one level of its indentation, or without all of it when it has less.
     */
    public function unindented(string $text): string
    {
        $most = strspn($text, " \t");
        $length = 0;

        while ($length < $most && $this->column(substr($text, 0, $length)) < $this->tabStop) {
            $length++;
        }

        return substr($text, $length);
    }

    /**
     * As much of some leading whitespace as reaches a column without passing it.
     */
    public function cutTo(string $whitespace, int $column): string
    {
        while ($whitespace !== '' && $this->column($whitespace) > $column) {
            $whitespace = substr($whitespace, 0, -1);
        }

        return $whitespace;
    }
}
