<?php

use App\Folders\Contents\Method;
use App\Folders\Contents\Summary;

it('says in a line how a run ended', function (array $counts, int $total, float $seconds, bool $wasCancelled, string $line) {
    expect(new Summary(Method::RULES, $counts, $total, $seconds, $wasCancelled)->line())->toBe($line);
})->with([
    'all compared' => [['BINARY_SAME' => 8000, 'IMPORTANT_DIFFERENCES' => 349], 8349, 1.214, false, 'Successfully compared 8,349 items. Completed in 1.21 seconds.'],
    'one' => [['BINARY_SAME' => 1], 1, 0.004, false, 'Successfully compared 1 item. Completed in 0.00 seconds.'],
    'some failed' => [['BINARY_SAME' => 5, 'NOT_COMPARABLE' => 2, 'NOT_COMPARED' => 1], 8, 2.0, false, 'Compared 5 of 8 items. 3 could not be compared. Completed in 2.00 seconds.'],
    'stopped' => [['BINARY_SAME' => 12], 1280, 0.5, true, 'Stopped after 0.50 seconds. Compared 12 of 1,280 items.'],
    'stopped with failures' => [['BINARY_SAME' => 1, 'NOT_COMPARABLE' => 1], 9, 0.5, true, 'Stopped after 0.50 seconds. Compared 1 of 9 items. 1 could not be compared.'],
    'stopped while folders were read' => [[], 0, 0.5, true, 'Stopped before anything was compared.'],
    'nothing there' => [[], 0, 0.5, false, 'There was nothing to compare.'],
    'a long one' => [['BINARY_SAME' => 2], 2, 75.9, false, 'Successfully compared 2 items. Completed in 1 minute 15 seconds.'],
    'a longer one' => [['BINARY_SAME' => 2], 2, 3600.0, false, 'Successfully compared 2 items. Completed in 60 minutes 0 seconds.'],
]);
