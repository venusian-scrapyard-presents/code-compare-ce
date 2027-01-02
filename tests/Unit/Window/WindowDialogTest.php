<?php

use App\Folders\Contents\Method;
use App\Window\WindowContentQuestion;
use App\Window\WindowDeleteQuestion;
use App\Window\WindowFolderQuestion;
use App\Window\WindowTransferQuestion;
use App\Workspace\DeletionCounter;
use App\Workspace\FolderDialog;
use App\Workspace\Forms\ReportForm;
use App\Workspace\SelectionCounter;
use App\Workspace\TransferCounter;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Navigation\Navigator;

/*
 * The app's own dialogs as the toolkit is asked for them: which view, what it is given, and what becomes of
 * the answer.
 */

beforeEach(function () {
    $this->hasWindow = true;
    $kit = Mockery::mock(Kit::class);
    $kit->shouldReceive('presentDialog')->andReturnUsing(function (string $view, array $props, Closure $answered): void {
        [$this->view, $this->props, $this->answer] = [$view, $props, $answered];
    });
    $kit->shouldReceive('openFile')->andReturnUsing(function (OpenRequest $request, Closure $answered): void {
        $this->answer = $answered;
    });
    $this->navigator = Mockery::mock(Navigator::class);
    $this->navigator->shouldReceive('attached')->andReturnUsing(fn () => $this->hasWindow);
    $this->navigator->shouldReceive('kit')->andReturn($kit);
    $this->given = [];
    $this->take = function (mixed ...$answer): void {
        $this->given[] = $answer;
    };
});

it('asks how to compare, and is asking until it is answered', function () {
    $question = new WindowContentQuestion($this->navigator);
    $counter = Mockery::mock(SelectionCounter::class);
    $question->ask($counter, Method::BINARY, $this->take);

    expect($this->view)->toBe('components.compare-contents')
        ->and($this->props)->toBe(['counter' => $counter, 'method' => Method::BINARY])
        ->and($question->isAsking())->toBeTrue();

    ($this->answer)(new DialogAnswered('main', false, 'so'));
    expect($this->given)->toBe([['so']])->and($question->isAsking())->toBeFalse();
});

it('asks whether to copy, and gives nothing when that is cancelled', function () {
    $question = new WindowTransferQuestion($this->navigator);
    $counter = Mockery::mock(TransferCounter::class);
    $question->ask($counter, $this->take);
    expect([$this->view, $this->props])->toBe(['components.transfer-files', ['counter' => $counter]]);

    ($this->answer)(new DialogAnswered('main', true, 'left over'));
    expect($this->given)->toBe([[null]])->and($question->isAsking())->toBeFalse();
});

it('asks whether to delete, and offers the trash only where there is one', function (?bool $toTrash, bool $hasTrash, bool $isOn) {
    $counter = Mockery::mock(DeletionCounter::class);
    new WindowDeleteQuestion($this->navigator)->ask($counter, $toTrash, $this->take);

    expect([$this->view, $this->props])->toBe(['components.delete-files', ['counter' => $counter, 'hasTrash' => $hasTrash, 'toTrash' => $isOn]]);
})->with(['none' => [null, false, false], 'on' => [true, true, true], 'off' => [false, true, false]]);

it('gives the plan to delete by and whether it goes to the trash, or no plan', function () {
    $question = new WindowDeleteQuestion($this->navigator);
    $question->ask(Mockery::mock(DeletionCounter::class), true, $this->take);
    ($this->answer)(new DialogAnswered('main', false, ['plan', true]));
    $question->ask(Mockery::mock(DeletionCounter::class), true, $this->take);
    ($this->answer)(new DialogAnswered('main', true));

    expect($this->given)->toBe([['plan', true], [null, false]]);
});

it('cancels by itself when there is no window', function () {
    $this->hasWindow = false;
    $question = new WindowDeleteQuestion($this->navigator);
    $question->ask(Mockery::mock(DeletionCounter::class), true, $this->take);

    expect($this->given)->toBe([[null, false]])->and($question->isAsking())->toBeFalse();
});

it('shows each form in its own view, and takes only a yes for one', function (mixed $answer, bool $isCancelled, bool $agreed) {
    $question = new WindowFolderQuestion($this->navigator);
    $form = new ReportForm([['/a', '/b']]);
    $question->ask(FolderDialog::REPORT, $form, $this->take);
    expect([$this->view, $this->props])->toBe(['components.report-files', ['form' => $form]])->and($question->isAsking())->toBeTrue();

    ($this->answer)(new DialogAnswered('main', $isCancelled, $answer));
    expect($this->given)->toBe([[$agreed]])->and($question->isAsking())->toBeFalse();
})->with(['agreed' => [true, false, true], 'cancelled' => [null, true, false], 'something else' => ['so', false, false]]);

it('has an application chosen with the panel, and is asking until then', function () {
    $question = new WindowFolderQuestion($this->navigator);
    $question->askApplication($this->take);
    expect($question->isAsking())->toBeTrue();

    ($this->answer)(new OpenAnswered('main', '/Applications/Editor.app'));
    expect($this->given)->toBe([['/Applications/Editor.app']])->and($question->isAsking())->toBeFalse();

    $this->hasWindow = false;
    $question->askApplication($this->take);
    expect(array_last($this->given))->toBe([null]);
});
