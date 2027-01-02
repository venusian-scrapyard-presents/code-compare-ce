<?php

namespace App\Workspace\Forms;

use App\Folders\Alterations\Item;
use App\Folders\Alterations\NewNames;
use App\Folders\Alterations\Renaming;
use App\Folders\EntryKind;
use App\Folders\Names;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Tree;
use InvalidArgumentException;

/**
 * The new names of the selected items: a name for one, and for several a mask or a pattern that makes one of each.
 */
class RenameForm implements Form
{
    /** @var list<string> The old names, each once. */
    private readonly array $old;

    /** The new name, with `*` and `?` in it for what differs when there are several. */
    public string $mask;

    public bool $usesPattern = false;

    public string $pattern = '';

    public string $replacement = '';

    /**
     * @param  non-empty-list<array{Row, Side}>  $picked
     */
    public function __construct(private readonly Tree $tree, private readonly array $picked)
    {
        $this->old = array_values(array_unique(array_map($this->nameOf(...), $picked)));
        $this->mask = NewNames::common($this->old);
    }

    /**
     * Whether all that is renamed has one name, as a pair of files has.
     */
    public function isOfOne(): bool
    {
        return count($this->old) === 1;
    }

    /**
     * The old names with the new ones, each pair once.
     *
     * @return list<array{string, string}>
     */
    public function names(): array
    {
        return array_map(null, $this->old, array_values($this->newNames()));
    }

    public function problem(): ?string
    {
        try {
            $names = $this->newNames();
            $taken = [];

            foreach ($this->picked as [$row, $side]) {
                $new = $names[$old = $this->nameOf([$row, $side])];

                if (! is_null($problem = NewNames::problemWith($new))) {
                    return $problem;
                }

                $key = "{$side->value} {$row->parent->id} ".self::key($new);

                if (isset($taken[$key])) {
                    return "Two items in one folder would be named “{$new}”.";
                }

                $taken[$key] = true;

                if ($new !== $old && $this->isThere($row, $side, $new)) {
                    return "There is something named “{$new}” already.";
                }
            }

            return null;
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
    }

    public function canStart(): bool
    {
        return is_null($this->problem()) && $this->items() !== [];
    }

    /**
     * What is to be done. An item whose name stays is not in it.
     *
     * @return list<Item>
     */
    public function items(): array
    {
        $names = $this->newNames();
        $items = [];

        foreach ($this->picked as [$row, $side]) {
            $entry = $row->entry($side);

            if (($new = $names[$entry->name]) !== $entry->name) {
                $kind = is_null($entry->target) ? $entry->kind : EntryKind::LINK;
                $items[] = new Item($row, $side, new Renaming($this->tree->base($side), $row->relativePath($side), $kind, $new));
            }
        }

        return $items;
    }

    /**
     * The new names by the old ones.
     *
     * @return array<string, string>
     */
    private function newNames(): array
    {
        $new = match (true) {
            ! $this->usesPattern => NewNames::byMask($this->old, $this->mask),
            $this->pattern === '' => $this->old,
            default => array_map(fn (string $name) => NewNames::byPattern($name, $this->pattern, $this->replacement), $this->old),
        };

        return array_combine($this->old, $new);
    }

    /**
     * @param  array{Row, Side}  $one
     */
    private function nameOf(array $one): string
    {
        return $one[0]->entry($one[1])->name;
    }

    /**
     * Whether another row of the same folder has a name.
     */
    private function isThere(Row $row, Side $side, string $name): bool
    {
        return array_any($row->parent->children, fn (Row $other) => $other !== $row
            && ! is_null($entry = $other->entry($side)) && self::key($entry->name) === self::key($name));
    }

    private static function key(string $name): string
    {
        return Names::composed(Names::withoutCase($name));
    }
}
