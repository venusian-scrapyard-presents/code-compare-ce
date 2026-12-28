<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Alignment\BlockKind;
use App\Text\Comparison;
use App\Text\ComparisonResult;
use App\Text\Document;
use App\Text\Settings;
use Tests\Fixtures\Alignments;
use Tests\Fixtures\SourceFiles;

/**
 * So many lines of made-up code, no two of them alike and none of them in a file made with another name.
 *
 * @return list<string>
 */
function unrelatedLines(string $name, int $count, int $seed): array
{
    $random = Alignments::seeded($seed);
    $words = ['$value', '$total', 'return', 'foreach', 'count', '->name', '= 0;', '($items)', '+=', 'if (', 'alpha', 'beta', 'gamma', 'delta'];
    $lines = [];

    for ($line = 0; $line < $count; $line++) {
        $text = "{$name}{$line}";

        for ($more = $random->getInt(3, 8); $more > 0; $more--) {
            $text .= ' '.$words[$random->getInt(0, count($words) - 1)];
        }

        $lines[] = $text;
    }

    return $lines;
}

it('aligns two files of 2,000 lines that have nothing in common', function () {
    $left = unrelatedLines('left', 2_000, 1);
    $right = unrelatedLines('right', 2_000, 2);
    $blocks = Alignments::blocks($left, $right);
    $rows = array_sum(array_map(fn ($block) => $block->count, $blocks));

    expect(Alignments::fault($blocks, 2_000, 2_000))->toBeNull()
        ->and($rows)->toBeGreaterThanOrEqual(2_000)->toBeLessThan(4_000);
});

it('aligns files with nothing in common that are longer than the skew tolerance, window by window', function () {
    $left = unrelatedLines('left', 700, 3);
    $right = unrelatedLines('right', 500, 4);
    $blocks = Alignments::blocks($left, $right, new Settings(skewTolerance: 150));
    $last = $blocks[count($blocks) - 1];

    expect(Alignments::fault($blocks, 700, 500))->toBeNull()
        ->and([$last->kind, $last->left, $last->count])->toBe([BlockKind::LEFT_ONLY, 600, 100]);
});

it('finds every changed line of a file of 20,000 lines of which one in a hundred changed', function (AlignmentMode $mode) {
    $left = array_slice(SourceFiles::long(1_538), 0, 20_000);
    $right = $left;
    $random = Alignments::seeded(9);
    $changed = [];

    foreach ($random->pickArrayKeys(range(1, 1_538), 200) as $step) {
        $at = SourceFiles::find($left, '            if ($item->kind === '.($step + 1).') {');
        $right[$at] .= ' // was '.$at;
        $changed[$at] = [$left[$at], $right[$at]];
    }

    ksort($changed);

    $comparison = Comparison::of(
        Document::fromBytes(implode("\n", $left)),
        Document::fromBytes(implode("\n", $right)),
        new Settings(alignment: $mode),
    );

    expect(Alignments::differences($left, $right, new Settings(alignment: $mode)))->toBe(array_values($changed))
        ->and($comparison)->toHaveCount(20_000)
        ->and($comparison->sections())->toBe(200)
        ->and($comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES);
})->with([
    'standard' => [AlignmentMode::STANDARD],
    'patience' => [AlignmentMode::PATIENCE],
    'Myers' => [AlignmentMode::MYERS],
    'unaligned' => [AlignmentMode::UNALIGNED],
]);
