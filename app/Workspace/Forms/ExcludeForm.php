<?php

namespace App\Workspace\Forms;

use App\Folders\NameFilter;
use App\Folders\Reach;
use App\Folders\Row;

/**
 * How much is left out of the comparison with the selected rows.
 */
class ExcludeForm implements Form
{
    public Reach $reach = Reach::PLACE;

    /**
     * @param  non-empty-list<Row>  $rows
     */
    public function __construct(private readonly array $rows) {}

    /**
     * What can be left out, with the words for it.
     *
     * @return list<array{Reach, string}>
     */
    public function choices(): array
    {
        $names = array_values(array_unique(array_map(fn (Row $row) => $row->name(), $this->rows)));
        $extensions = array_unique(array_map(fn (Row $row) => $row->isFolder() ? null : Reach::extension($row->name()), $this->rows));
        $choices = [
            [Reach::PLACE, count($this->rows) === 1 ? 'This item alone' : 'These '.number_format(count($this->rows)).' items alone'],
            [Reach::NAME, count($names) === 1 ? "Everything named “{$names[0]}”" : 'Everything with one of these '.number_format(count($names)).' names'],
        ];

        return count($extensions) === 1 && ! is_null($extensions[0])
            ? [...$choices, [Reach::EXTENSION, "Every file that ends in “.{$extensions[0]}”"]]
            : $choices;
    }

    /**
     * What is added to the filter, as it is written there.
     */
    public function masks(): string
    {
        return (string) new NameFilter(excludeFiles: $this->reach->masks($this->rows)[0], excludeFolders: $this->reach->masks($this->rows)[1]);
    }

    /**
     * A filter that leaves this out as well.
     */
    public function added(NameFilter $filter): NameFilter
    {
        return $filter->excluding(...$this->reach->masks($this->rows));
    }

    public function problem(): ?string
    {
        return null;
    }

    public function canStart(): bool
    {
        return true;
    }
}
