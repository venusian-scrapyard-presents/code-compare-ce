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

it('aligns two files that have nothing in common and are longer than a block of lines on one side', function () {
    $left = unrelatedLines('left', 250, 1);
    $right = unrelatedLines('right', 250, 2);
    $blocks = Alignments::blocks($left, $right);
    $rows = array_sum(array_map(fn ($block) => $block->count, $blocks));

    expect(Alignments::fault($blocks, 250, 250))->toBeNull()
        ->and($rows)->toBeGreaterThanOrEqual(250)->toBeLessThan(500);
});

it('aligns files with nothing in common that are longer than the skew tolerance, window by window', function () {
    $left = unrelatedLines('left', 700, 3);
    $right = unrelatedLines('right', 500, 4);
    $blocks = Alignments::blocks($left, $right, new Settings(skewTolerance: 150));
    $last = $blocks[count($blocks) - 1];

    expect(Alignments::fault($blocks, 700, 500))->toBeNull()
        ->and([$last->kind, $last->left, $last->count])->toBe([BlockKind::LEFT_ONLY, 600, 100]);
});

it('finds every changed line of a long file whose methods are nearly alike', function (AlignmentMode $mode) {
    $left = array_slice(SourceFiles::long(100), 0, 1_300);
    $right = $left;
    $random = Alignments::seeded(9);
    $changed = [];

    foreach ($random->pickArrayKeys(range(1, 99), 13) as $step) {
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
        ->and($comparison)->toHaveCount(1_300)
        ->and($comparison->sections())->toBe(13)
        ->and($comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES);
})->with([
    'standard' => [AlignmentMode::STANDARD],
    'patience' => [AlignmentMode::PATIENCE],
    'Myers' => [AlignmentMode::MYERS],
    'unaligned' => [AlignmentMode::UNALIGNED],
]);
