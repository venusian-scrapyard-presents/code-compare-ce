<?php

namespace Tests\Fixtures;

use App\Text\Alignment\Block;
use App\Text\Comparison;
use App\Text\Document;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditingAids;
use App\Text\Line;
use App\Text\LineComparer;
use App\Text\Row;
use App\Text\Saving\TextFile;
use App\Text\Saving\TextPair;
use App\Text\Settings;
use App\Text\Side;

/**
 * Comparisons to edit, written and read as pictures: one string for each row, the two texts with a
 * `|` between them and `~` for a gap, such as `a|a` and `b|~`. Nothing is on disk.
 */
class EditedPairs
{
    /**
     * A comparison with exactly these rows, whatever an alignment would have made of the texts.
     *
     * @param  list<string>  $rows
     * @param  string  $ending  The ending of every line but the last of each side.
     */
    public static function aligned(
        array $rows,
        Settings $settings = new Settings,
        EditingAids $aids = new EditingAids,
        string $ending = "\n",
    ): EditableComparison {
        $texts = [[], []];
        $blocks = [];

        foreach ($rows as $row) {
            [$left, $right] = explode('|', $row);
            $place = [count($texts[0]), count($texts[1])];

            $blocks[] = match (true) {
                $left === '~' => Block::rightOnly(...$place, count: 1),
                $right === '~' => Block::leftOnly(...$place, count: 1),
                default => Block::paired(...$place, count: 1),
            };

            foreach ([$left, $right] as $side => $text) {
                if ($text !== '~') {
                    $texts[$side][] = $text;
                }
            }
        }

        [$left, $right] = array_map(fn (array $lines) => Document::fromBytes(implode($ending, $lines)), $texts);

        return self::editing(Comparison::fromBlocks($left, $right, $settings, $blocks), $aids);
    }

    /**
     * Two texts, aligned as a comparison aligns them.
     */
    public static function of(
        string $left,
        string $right,
        Settings $settings = new Settings,
        EditingAids $aids = new EditingAids,
    ): EditableComparison {
        return self::editing(Comparison::of(Document::fromBytes($left), Document::fromBytes($right), $settings), $aids);
    }

    /**
     * @return list<string>
     */
    public static function rows(EditableComparison $editing): array
    {
        $comparison = $editing->comparison;
        $text = fn (Row $row, Side $side) => $row->has($side) ? $comparison->document($side)->line($row->line($side))->text : '~';

        return array_map(fn (Row $row) => $text($row, Side::LEFT).'|'.$text($row, Side::RIGHT), $comparison->rows());
    }

    /**
     * Everything an undo has to bring back: the bytes of both sides, every row with its result,
     * and the edit state of every line.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(EditableComparison $editing): array
    {
        $comparison = $editing->comparison;
        $states = fn (Side $side) => array_map(
            fn (int $line) => $editing->editState($side, $line)->name,
            array_keys($comparison->document($side)->lines()),
        );

        return [
            'left' => $comparison->left->toBytes(),
            'right' => $comparison->right->toBytes(),
            'rows' => array_map(fn (Row $row) => [$row->left, $row->right, $row->result->name], $comparison->rows()),
            'states' => [$states(Side::LEFT), $states(Side::RIGHT)],
        ];
    }

    /**
     * What is wrong with the rows of a comparison, or null: every line of both sides once and in
     * order, and every row with the result comparing it now would give.
     */
    public static function fault(EditableComparison $editing): ?string
    {
        $comparison = $editing->comparison;
        $comparer = new LineComparer($comparison->settings);
        $next = [0, 0];

        foreach ($comparison->rows() as $index => $row) {
            foreach (Side::cases() as $place => $side) {
                if ($row->has($side) && $row->line($side) !== $next[$place]++) {
                    return "row {$index} has line {$row->line($side)} of {$side->name}";
                }
            }

            $line = fn (Side $side): ?Line => $row->has($side) ? $comparison->document($side)->line($row->line($side)) : null;

            if ($row->result !== $comparer->compare($line(Side::LEFT), $line(Side::RIGHT))) {
                return "row {$index} was not compared again";
            }
        }

        return $next === [count($comparison->left), count($comparison->right)] ? null : 'a line has no row';
    }

    private static function editing(Comparison $comparison, EditingAids $aids): EditableComparison
    {
        $file = fn (string $name) => new TextFile(sys_get_temp_dir().DIRECTORY_SEPARATOR."codecompare-{$name}-not-on-disk.txt", null);

        return new EditableComparison(new TextPair($comparison, $file('left'), $file('right')), $aids);
    }
}
