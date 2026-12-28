<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Comparison;
use App\Text\ComparisonResult;
use App\Text\Document;
use App\Text\Settings;
use Tests\Fixtures\Alignments;
use Tests\Fixtures\SourceFiles;

beforeEach(function () {
    $this->left = SourceFiles::calculator();
    $this->right = $this->left;
});

it('shows an edited line on one row with its new text', function () {
    $this->right[SourceFiles::find($this->right, '            return 0.05;')] = '            return 0.075;';

    expect(Alignments::differences($this->left, $this->right))->toBe([
        ['            return 0.05;', '            return 0.075;'],
    ]);
});

it('shows a line rewritten beyond recognition on one row with its replacement', function () {
    $this->right[SourceFiles::find($this->right, '        return $invoice->dueDate < $today;')] = '        throw new LogicException;';

    expect(Alignments::differences($this->left, $this->right))->toBe([
        ['        return $invoice->dueDate < $today;', '        throw new LogicException;'],
    ]);
});

it('shows lines inserted in the middle as added rows', function () {
    $at = SourceFiles::find($this->right, '        return $subtotal;');
    array_splice($this->right, $at, 0, ['        $subtotal -= $invoice->credit;', '']);

    expect(Alignments::differences($this->left, $this->right))->toBe([
        [null, '        $subtotal -= $invoice->credit;'],
        [null, ''],
    ]);
});

it('shows a new method between two others as added rows, with the methods around it untouched', function () {
    $method = [
        '    public function refund(Invoice $invoice): float',
        '    {',
        '        return -1 * $this->total($invoice);',
        '    }',
        '',
    ];
    array_splice($this->right, SourceFiles::find($this->right, '    public function isOverdue(Invoice $invoice, DateTimeInterface $today): bool'), 0, $method);

    expect(Alignments::differences($this->left, $this->right))->toBe(array_map(fn (string $line) => [null, $line], $method));
});

it('shows a deleted method as removed rows', function () {
    $at = SourceFiles::find($this->right, '    public function tax(Invoice $invoice): float');
    $method = array_splice($this->right, $at, 5);

    expect(Alignments::differences($this->left, $this->right))->toBe(array_map(fn (string $line) => [$line, null], $method))
        ->and($method[4])->toBe('');
});

it('shows a moved method as removed where it was and added where it went', function () {
    $at = SourceFiles::find($this->right, '    public function isOverdue(Invoice $invoice, DateTimeInterface $today): bool');
    $method = array_splice($this->right, $at, 8);
    array_splice($this->right, $at, 1);
    array_splice($this->right, SourceFiles::find($this->right, '}'), 0, ['', ...$method]);

    expect(Alignments::differences($this->left, $this->right))->toBe([
        ...array_map(fn (string $line) => [$line, null], [...$method, '']),
        ...array_map(fn (string $line) => [null, $line], ['', ...$method]),
    ]);
});

it('shows blank lines added and removed as rows with a gap, and nothing else as changed', function () {
    array_splice($this->right, SourceFiles::find($this->right, '        $subtotal = 0.0;') + 1, 1);
    array_splice($this->right, SourceFiles::find($this->right, '            return 0.1;'), 0, ['']);
    array_splice($this->right, SourceFiles::find($this->right, '    private float $taxRate;'), 0, ['', "\t"]);

    $comparison = Comparison::of(
        Document::fromBytes(implode("\n", $this->left)),
        Document::fromBytes(implode("\n", $this->right)),
    );

    expect(Alignments::differences($this->left, $this->right))->toBe([[null, ''], [null, "\t"], ['', null], [null, '']])
        ->and(Alignments::shape(Alignments::blocks($this->left, $this->right)))->toBe([
            'paired 10', 'right_only 2', 'paired 10', 'left_only 1', 'paired 29', 'right_only 1', 'paired 10',
        ])
        ->and($comparison->result())->toBe(ComparisonResult::UNIMPORTANT_DIFFERENCES)
        ->and($comparison->sections())->toBe(3)
        ->and($comparison->sections(ignoringUnimportant: true))->toBe(0);
});

it('pairs every line with itself when only the indentation changed', function () {
    $this->right = array_map(fn (string $line) => preg_replace_callback(
        '/^(    )+/',
        fn (array $indent) => str_repeat("\t", intdiv(strlen($indent[0]), 4)),
        $line,
    ), $this->right);

    $comparison = Comparison::of(
        Document::fromBytes(implode("\n", $this->left)),
        Document::fromBytes(implode("\n", $this->right)),
    );

    expect(Alignments::rows($this->left, $this->right))->toBe(array_map(fn (int $line) => [$line, $line], array_keys($this->left)))
        ->and(count(Alignments::differences($this->left, $this->right)))->toBe(count(array_filter($this->left, fn (string $line) => str_starts_with($line, ' '))))
        ->and($comparison->result())->toBe(ComparisonResult::UNIMPORTANT_DIFFERENCES);
});

it('shows a changed signature and a changed body as two changed rows with the lines between them the same', function () {
    $this->right[SourceFiles::find($this->right, '    public function tax(Invoice $invoice): float')] = '    public function tax(Invoice $invoice, int $places = 2): float';
    $this->right[SourceFiles::find($this->right, '        return round($this->subtotal($invoice) * $this->taxRate, 2);')] = '        return round($this->subtotal($invoice) * $this->taxRate, $places);';

    expect(Alignments::differences($this->left, $this->right))->toBe([
        ['    public function tax(Invoice $invoice): float', '    public function tax(Invoice $invoice, int $places = 2): float'],
        ['        return round($this->subtotal($invoice) * $this->taxRate, 2);', '        return round($this->subtotal($invoice) * $this->taxRate, $places);'],
    ]);
});

it('shows two lines replaced by three with the lines most alike on one row', function () {
    $at = SourceFiles::find($this->right, '        if ($invoice->paid) {');
    array_splice($this->right, $at, 2, ['        if ($invoice->paid || $invoice->void) {', '            $this->log($invoice);', '            return false; // settled']);

    expect(Alignments::differences($this->left, $this->right))->toBe([
        ['        if ($invoice->paid) {', '        if ($invoice->paid || $invoice->void) {'],
        [null, '            $this->log($invoice);'],
        ['            return false;', '            return false; // settled'],
    ]);
});

it('finds one changed line in a long file', function (AlignmentMode $mode) {
    $left = SourceFiles::long(400);
    $right = $left;
    $at = SourceFiles::find($right, '            if ($item->kind === 371) {');
    $right[$at + 1] = '                $total -= $item->amount;';

    expect(count($left))->toBe(5_206)
        ->and(Alignments::differences($left, $right, new Settings(alignment: $mode)))->toBe([
            ['                $total += $item->amount;', '                $total -= $item->amount;'],
        ]);
})->with(AlignmentMode::cases());

it('finds a change, an insertion and a deletion far apart in a long file', function (AlignmentMode $mode) {
    $left = SourceFiles::long(400);
    $right = $left;
    $right[SourceFiles::find($right, '    public function step390(array $items): int')] = '    public function last(array $items): int';
    array_splice($right, SourceFiles::find($right, '            if ($item->kind === 200) {'), 0, ['            $this->seen++;']);
    array_splice($right, SourceFiles::find($right, '    public function step12(array $items): int') + 2, 1);

    expect(Alignments::differences($left, $right, new Settings(alignment: $mode)))->toBe([
        ['        $total = 0;', null],
        [null, '            $this->seen++;'],
        ['    public function step390(array $items): int', '    public function last(array $items): int'],
    ]);
})->with([
    'standard' => [AlignmentMode::STANDARD],
    'patience' => [AlignmentMode::PATIENCE],
    'Myers' => [AlignmentMode::MYERS],
]);

it('shows a method deleted from a long file of look-alike methods as one removed block', function () {
    $left = SourceFiles::long(400);
    $right = $left;
    $method = array_splice($right, SourceFiles::find($right, '    public function step150(array $items): int'), 13);

    expect(Alignments::differences($left, $right))->toBe(array_map(fn (string $line) => [$line, null], $method));
});
