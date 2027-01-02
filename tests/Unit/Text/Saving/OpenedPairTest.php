<?php

use App\Text\ComparisonResult;
use App\Text\Editing\EditableComparison;
use App\Text\Encoding;
use App\Text\RowRuns;
use App\Text\Saving\OpenedPair;
use App\Text\Saving\PairSource;
use App\Text\Saving\TextPair;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
});

afterEach(function () {
    $this->files->remove();
});

it('opens a pair as its source reads it', function () {
    $source = new PairSource($this->files->write("a\nb", 'left'), $this->files->write("a\nc", 'right'), state: 3, saves: 2);
    $opened = OpenedPair::read($source);

    $known = fn (TextPair $pair) => [
        $pair->comparison->left->lines(), $pair->comparison->right->lines(), $pair->comparison->rows(),
        $pair->comparison->settings, $pair->comparison->isComplete(), $pair->left, $pair->right, $pair->state, $pair->saves,
    ];
    $handedOver = unserialize(serialize($opened));

    expect($known($opened->pair))->toEqual($known($source->read()))
        ->and($opened->pair->state)->toBe(3)
        ->and($opened->error(Side::LEFT))->toBeNull()
        ->and($known($handedOver->pair))->toEqual($known($opened->pair))
        ->and([$handedOver->leftError, $handedOver->seconds])->toBe([$opened->leftError, $opened->seconds]);
});

it('compares a file with nothing on the other side as an empty text', function () {
    $opened = OpenedPair::read(new PairSource($this->files->write("one\ntwo\n", 'left'), ''));
    $editing = new EditableComparison($opened->pair);

    expect($editing->comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES)
        ->and($editing->comparison->row(0)->right)->toBeNull()
        ->and($editing->isReadOnly(Side::RIGHT))->toBeFalse()
        ->and($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and($editing->isReadOnly(Side::LEFT))->toBeFalse();
});

it('says for each side why it could not be read', function () {
    $opened = OpenedPair::read(new PairSource($this->files->at('missing'), $this->files->at('')));

    expect($opened->pair)->toBeNull()
        ->and($opened->error(Side::LEFT))->toContain('missing')->toContain('does not exist')
        ->and($opened->error(Side::RIGHT))->toContain('is not a file');
});

it('reads a side in the encoding that was chosen for it', function () {
    $path = $this->files->write("\xE9", 'left');
    $opened = OpenedPair::read(new PairSource($path, $path, leftEncoding: Encoding::WINDOWS_1252));

    expect($opened->pair->comparison->left->line(0)->text)->toBe('é')
        ->and($opened->pair->left->chosen)->toBe(Encoding::WINDOWS_1252);
});

it('tells of rows while it finds them, which together are the rows it comes to', function () {
    $lines = array_map(fn (int $number) => "line({$number});", range(1, 600));
    $other = array_replace($lines, [3 => 'x();', 300 => 'y();', 599 => 'z();']);
    $told = [];
    $opened = OpenedPair::read(
        new PairSource($this->files->write(implode("\n", $lines), 'left'), $this->files->write(implode("\n", $other), 'right')),
        function (?TextPair $pair, RowRuns $rows) use (&$told): void {
            $told[] = [$pair, $rows];
        },
        every: 0.0,
    );
    $rows = new RowRuns;
    array_map(fn (array $one) => $rows->addAll($one[1]), $told);
    $seen = count($rows);

    expect($told[0][0]->comparison)->toHaveCount(0)
        ->and(array_filter(array_column(array_slice($told, 1), 0)))->toBe([])
        ->and(count($told))->toBeGreaterThan(1)
        ->and($seen)->toBe(600)
        ->and(iterator_to_array($rows->runs(), false))->toBe(iterator_to_array($opened->pair->comparison->runs()->runs(), false));
});
