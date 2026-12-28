<?php

namespace App\Text\Editing;

use App\Text\Comparison;
use App\Text\Line;
use App\Text\Side;
use InvalidArgumentException;

/**
 * What an edit of one side does to its lines and to the rows. It works out changes and makes none,
 * and it never aligns: an edit reaches the rows it touches and no others.
 */
readonly class LineEdits
{
    public function __construct(
        private Comparison $comparison,
    ) {}

    /**
     * Put text in at a place. New lines fill the gaps directly below on this side first, and the
     * rest get rows of their own.
     *
     * A line whose text ends up whole in the last of the lines, because only complete lines went in
     * before it, keeps its row, and the new lines go above it.
     *
     * @param  non-empty-list<Line>  $lines  The text, as `Document::split()` gives it.
     */
    public function insert(Side $side, Position $at, array $lines): Insertion
    {
        return $at->isOnGap()
            ? $this->insertOnGap($side, $at->row, $lines)
            : $this->insertInLine($side, $at->line, $this->offsetIn($side, $at), $lines);
    }

    /**
     * Put one empty line in, so that it gets the given number.
     */
    public function insertLine(Side $side, int $number): Insertion
    {
        $row = $number === 0 ? 0 : $this->comparison->rowOf($side, $number - 1) + 1;
        $lines = [new Line('')];
        $gaps = $this->gapsFrom($side, $row, 1);
        $draft = new Draft($this->comparison, $row, $gaps);

        $this->fill($draft, $side, $row, $gaps, $lines);

        return new Insertion($draft->change(), Position::inLine($number), $number, $number);
    }

    /**
     * Take out the text between two places, given in either order. Lines that go as a whole leave
     * the others on their rows; otherwise what is left of the last line joins the first.
     *
     * @return array{Change|null, Position} The change, and the place where the text was.
     */
    public function delete(Side $side, Position $one, Position $other): array
    {
        [$start] = $this->ordered($side, $one, $other);
        [$from, $to] = $this->stretch($side, $one, $other);

        if (is_null($from)) {
            return [null, $start];
        }

        $document = $this->comparison->document($side);
        $first = $document->line($from->line);
        $last = $document->line($to->line);
        $row = $this->comparison->rowOf($side, $from->line);

        if ($from->line < $to->line && $from->offset === 0 && $to->offset === 0) {
            return [$this->remove($side, range($row, $this->comparison->rowOf($side, $to->line - 1))), $from];
        }

        $end = $this->comparison->rowOf($side, $to->line);
        $draft = new Draft($this->comparison, $row, $end - $row + 1);
        $joined = new Line(substr($first->text, 0, $from->offset).substr($last->text, $to->offset), $last->ending);

        $draft->put($row, $side, $joined->equals($first) ? $first : $joined);

        for ($below = $row + 1; $below <= $end; $below++) {
            $draft->put($below, $side, null);
        }

        return [$draft->change(), $from];
    }

    /**
     * The text between two places, given in either order, with the line endings in it.
     */
    public function text(Side $side, Position $one, Position $other): string
    {
        [$from, $to] = $this->stretch($side, $one, $other);

        if (is_null($from)) {
            return '';
        }

        $document = $this->comparison->document($side);
        $text = '';

        for ($number = $from->line; $number < $to->line; $number++) {
            $text .= $document->line($number)->text.$document->line($number)->ending->value;
        }

        return substr($text.substr($document->line($to->line)->text, 0, $to->offset), $from->offset);
    }

    /**
     * Take the lines of one side out of some rows. A row with a line opposite stays, with a gap.
     *
     * @param  list<int>  $rows
     */
    public function remove(Side $side, array $rows): ?Change
    {
        return $this->change($rows, function (Draft $draft, int $row) use ($side) {
            $draft->put($row, $side, null);
        });
    }

    /**
     * Give the lines of one side on some rows another text. Rows with a gap are passed over.
     *
     * @param  list<int>  $rows
     * @param  callable(string): string  $rewrite
     */
    public function rewrite(Side $side, array $rows, callable $rewrite): ?Change
    {
        return $this->change($rows, function (Draft $draft, int $row) use ($side, $rewrite) {
            $number = $this->comparison->row($row)->line($side);

            if (is_null($number)) {
                return;
            }

            $line = $this->comparison->document($side)->line($number);
            $text = $rewrite($line->text);

            if ($text !== $line->text) {
                $draft->put($row, $side, new Line($text, $line->ending));
            }
        });
    }

    /**
     * Two places in the order they stand on the side.
     *
     * @return array{Position, Position}
     */
    private function ordered(Side $side, Position $one, Position $other): array
    {
        $place = fn (Position $position) => $position->isOnGap()
            ? [$this->gapRow($side, $position->row), 0]
            : [$this->comparison->rowOf($side, $position->line), $this->offsetIn($side, $position)];

        return $place($one) <= $place($other) ? [$one, $other] : [$other, $one];
    }

    /**
     * The offset of a place in its line, which must be there.
     */
    public function offsetIn(Side $side, Position $position): int
    {
        $text = $this->comparison->document($side)->line($position->line)->text;
        $offset = $position->offset;

        if ($offset > strlen($text) || ($offset < strlen($text) && (ord($text[$offset]) & 0xC0) === 0x80)) {
            throw new InvalidArgumentException("Offset {$offset} is not at a character of line {$position->line}.");
        }

        return $offset;
    }

    /**
     * @param  non-empty-list<Line>  $lines
     */
    private function insertInLine(Side $side, int $number, int $offset, array $lines): Insertion
    {
        $line = $this->comparison->document($side)->line($number);
        $row = $this->comparison->rowOf($side, $number);
        $last = count($lines) - 1;
        $caret = Position::inLine($number + $last, strlen($lines[$last]->text) + ($last === 0 ? $offset : 0));

        $lines[0] = new Line(substr($line->text, 0, $offset).$lines[0]->text, $lines[0]->ending);
        $lines[$last] = new Line($lines[$last]->text.substr($line->text, $offset), $line->ending);

        $goesAbove = $last > 0 && $line->text !== ''
            && ($offset === 0 || ($lines[$last]->text === $line->text && $lines[0]->text !== $line->text));
        $kept = $goesAbove ? $last : 0;
        $keptLine = $lines[$kept]->equals($line) ? $line : $lines[$kept];
        $new = $goesAbove ? array_slice($lines, 0, $last) : array_slice($lines, 1);

        if ($goesAbove) {
            $top = $number === 0 ? 0 : $this->comparison->rowOf($side, $number - 1) + 1;
            $gaps = min($row - $top, count($new));
            $draft = new Draft($this->comparison, $top, $row - $top + 1);
        } else {
            $top = $row + 1;
            $gaps = $this->gapsFrom($side, $top, count($new));
            $draft = new Draft($this->comparison, $row, $gaps + 1);
        }

        $draft->put($row, $side, $keptLine);
        $this->fill($draft, $side, $top, $gaps, $new);

        return new Insertion(
            $draft->change(),
            $caret,
            $number,
            $goesAbove && $caret->offset === 0 ? $caret->line - 1 : $caret->line,
        );
    }

    /**
     * Text put in on a gap makes lines of its own after the nearest line above. Past the end of the
     * file, blank lines come first, so that the text lands on the row it was meant for.
     *
     * @param  non-empty-list<Line>  $lines
     */
    private function insertOnGap(Side $side, int $row, array $lines): Insertion
    {
        $next = $this->comparison->lineFrom($side, $this->gapRow($side, $row));
        $top = $next === 0 ? 0 : $this->comparison->rowOf($side, $next - 1) + 1;
        $isPastEnd = $next === count($this->comparison->document($side));
        $blanks = $isPastEnd ? $row - $top : 0;
        $first = $next + $blanks;
        $last = count($lines) - 1;
        $caret = Position::inLine($first + $last, strlen($lines[$last]->text));
        $lastLine = $first + $last;

        // The line that follows already starts where the text ends, so it needs no empty line there.
        if ($last > 0 && $lines[$last]->text === '' && ! $isPastEnd) {
            array_pop($lines);
            $lastLine--;
        }

        // Each blank line is an object of its own, since the edit state goes by the object.
        if ($blanks > 0) {
            $lines = [...array_map(fn () => new Line(''), range(1, $blanks)), ...$lines];
        }

        $gaps = $this->gapsFrom($side, $top, count($lines));
        $draft = new Draft($this->comparison, $top, $gaps);
        $this->fill($draft, $side, $top, $gaps, $lines);

        return new Insertion($draft->change(), $caret, $first, $lastLine);
    }

    /**
     * Put new lines on a run of gaps from its top, and on new rows after it when they are more.
     *
     * @param  list<Line>  $lines
     */
    private function fill(Draft $draft, Side $side, int $row, int $gaps, array $lines): void
    {
        foreach (array_slice($lines, 0, $gaps) as $index => $line) {
            $draft->put($row + $index, $side, $line);
        }

        $draft->add($row + $gaps, $side, array_slice($lines, $gaps));
    }

    /**
     * How many rows from one down have a gap on a side, counted up to a number that is enough.
     */
    private function gapsFrom(Side $side, int $row, int $enough): int
    {
        $gaps = 0;

        while ($gaps < $enough && $row + $gaps < count($this->comparison) && ! $this->comparison->row($row + $gaps)->has($side)) {
            $gaps++;
        }

        return $gaps;
    }

    private function gapRow(Side $side, int $row): int
    {
        if ($row < count($this->comparison) && $this->comparison->row($row)->has($side)) {
            throw new InvalidArgumentException("Row {$row} has a line on this side, not a gap.");
        }

        return $row;
    }

    /**
     * Two places as places in lines, in order, or nulls when no text lies between them. A stretch
     * that starts on a gap starts with the line below it; one that ends on a gap ends with the text
     * of the line above.
     *
     * @return array{Position, Position}|array{null, null}
     */
    private function stretch(Side $side, Position $one, Position $other): array
    {
        [$from, $to] = $this->ordered($side, $one, $other);
        $document = $this->comparison->document($side);

        if ($from->isOnGap()) {
            $from = Position::inLine($this->comparison->lineFrom($side, $from->row));
        }

        if ($to->isOnGap()) {
            $above = $this->comparison->lineFrom($side, $to->row) - 1;
            $to = $above < 0 ? Position::inLine(0) : Position::inLine($above, strlen($document->line($above)->text));
        }

        return [$from->line, $from->offset] < [$to->line, $to->offset] ? [$from, $to] : [null, null];
    }

    /**
     * @param  list<int>  $rows
     * @param  callable(Draft, int): void  $edit
     */
    private function change(array $rows, callable $edit): ?Change
    {
        if ($rows === []) {
            return null;
        }

        foreach ($rows as $row) {
            $this->comparison->row($row);
        }

        $draft = new Draft($this->comparison, min($rows), max($rows) - min($rows) + 1);

        foreach ($rows as $row) {
            $edit($draft, $row);
        }

        return $draft->change();
    }
}
