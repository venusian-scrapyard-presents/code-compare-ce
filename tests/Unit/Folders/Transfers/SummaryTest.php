<?php

use App\Folders\Transfers\Action;
use App\Folders\Transfers\Summary;

it('says how it went in a line', function (Summary $summary, string $line) {
    expect($summary->line())->toBe($line);
})->with([
    'all copied' => [new Summary(Action::COPY, 24, 0, 24, 0.312, false), 'Successfully copied 24 items. Completed in 0.31 seconds.'],
    'one moved' => [new Summary(Action::MOVE, 1, 0, 1, 61.0, false), 'Successfully moved 1 item. Completed in 1 minute 1 seconds.'],
    'some not' => [new Summary(Action::COPY, 1198, 2, 1200, 3.0, false), 'Copied 1,198 of 1,200 items. 2 could not be copied. Completed in 3.00 seconds.'],
    'none' => [new Summary(Action::MOVE, 0, 1, 1, 0.1, false), 'Moved 0 of 1 item. 1 could not be moved. Completed in 0.10 seconds.'],
    'stopped' => [new Summary(Action::COPY, 40, 0, 300, 1.5, true), 'Stopped after 1.50 seconds. Copied 40 of 300 items.'],
    'stopped with errors' => [new Summary(Action::MOVE, 40, 1, 300, 1.5, true), 'Stopped after 1.50 seconds. Moved 40 of 300 items. 1 could not be moved.'],
    'stopped at once' => [new Summary(Action::COPY, 0, 0, 300, 0.0, true), 'Stopped before anything was copied.'],
    'nothing' => [new Summary(Action::COPY, 0, 0, 0, 0.0, false), 'There was nothing to copy.'],
]);
