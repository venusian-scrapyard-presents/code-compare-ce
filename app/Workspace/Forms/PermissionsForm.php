<?php

namespace App\Workspace\Forms;

use App\Folders\Alterations\Item;
use App\Folders\Alterations\Permitting;
use App\Folders\EntryKind;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Transfers\Disk;
use App\Folders\Tree;

/**
 * Who may read, write and run the selected items. Only what the user changes is changed, so items that differ in
 * the rest go on differing.
 */
class PermissionsForm implements Form
{
    /** @var array<int, bool> What the user has set, by the permission's bit. */
    private array $changes = [];

    /** @var list<int> The permissions the items have now. */
    private array $modes = [];

    /**
     * @param  non-empty-list<array{Row, Side}>  $picked
     */
    public function __construct(private readonly Tree $tree, private readonly array $picked)
    {
        foreach ($picked as [$row, $side]) {
            $stat = is_null($row->entry($side)->target) ? Disk::look($tree->path($row, $side)) : null;

            if (! is_null($stat)) {
                $this->modes[] = $stat['mode'] & 0777;
            }
        }
    }

    /**
     * Every permission there is, as its bit, by who has it and what it allows.
     *
     * @return array<string, array<string, int>>
     */
    public static function all(): array
    {
        return [
            'Owner' => ['Read' => 0400, 'Write' => 0200, 'Run or open' => 0100],
            'Group' => ['Read' => 0040, 'Write' => 0020, 'Run or open' => 0010],
            'Others' => ['Read' => 0004, 'Write' => 0002, 'Run or open' => 0001],
        ];
    }

    /**
     * Whether the items will have a permission, or null while some have it and some do not.
     */
    public function has(int $bit): ?bool
    {
        $having = count(array_filter($this->modes, fn (int $mode) => ($mode & $bit) !== 0));

        return $this->changes[$bit] ?? match ($having) {
            0 => false,
            count($this->modes) => true,
            default => null,
        };
    }

    public function set(int $bit, bool $isAllowed): void
    {
        $this->changes[$bit] = $isAllowed;
    }

    public function problem(): ?string
    {
        return $this->modes === [] ? 'None of these items has permissions of its own.' : null;
    }

    public function canStart(): bool
    {
        return $this->changes !== [] && is_null($this->problem());
    }

    /**
     * @return list<Item>
     */
    public function items(): array
    {
        $allow = array_sum(array_keys(array_filter($this->changes)));
        $forbid = array_sum(array_keys(array_filter($this->changes, fn (bool $isAllowed) => ! $isAllowed)));

        return array_map(function (array $one) use ($allow, $forbid): Item {
            [$row, $side] = $one;
            $kind = is_null($row->entry($side)->target) ? $row->entry($side)->kind : EntryKind::LINK;

            return new Item($row, $side, new Permitting($this->tree->base($side), $row->relativePath($side), $kind, $allow, $forbid));
        }, $this->picked);
    }
}
