<?php

use App\Window\WindowQuestions;
use App\Workspace\Question;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Contracts\Toolkits\Dialogs\SaveRequest;
use Surface\Contracts\Toolkits\Mail\Windows\AlertAnswered;
use Surface\Contracts\Toolkits\Mail\Windows\SaveAnswered;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Navigation\Navigator;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->hasWindow = true;
    $kit = Mockery::mock(Kit::class);
    $kit->shouldReceive('alert')->andReturnUsing(function (Alert $alert, Closure $answered): void {
        [$this->alert, $this->answer] = [$alert, $answered];
    });
    $kit->shouldReceive('saveFile')->andReturnUsing(function (SaveRequest $request, Closure $answered): void {
        [$this->request, $this->answer] = [$request, $answered];
    });
    $navigator = Mockery::mock(Navigator::class);
    $navigator->shouldReceive('attached')->andReturnUsing(fn () => $this->hasWindow);
    $navigator->shouldReceive('kit')->andReturn($kit);
    $this->loop = TurnedLoop::make();
    $this->questions = new WindowQuestions($navigator, $this->loop);
    $this->given = [];
    $this->take = function (int|string|null $answer): void {
        $this->given[] = $answer;
    };
});

it('says which answer cancels and which loses something', function (Question $question, int $cancel, int $destructive) {
    $this->questions->ask($question, fn () => null);

    expect([$this->alert->buttons, $this->alert->default, $this->alert->cancel, $this->alert->destructive])
        ->toBe([$question->answers, 0, $cancel, $destructive]);
})->with([
    'both' => [fn () => new Question('Save?', '', ['Save', 'Cancel', 'Discard'], loses: 'Discard'), 1, 2],
    'neither' => [fn () => new Question('So it is.', '', ['OK']), -1, -1],
]);

it('gives the button that was pressed on the next turn, and is asking until then', function () {
    $this->questions->ask(new Question('Save?', '', ['Save', 'Cancel']), $this->take);
    expect($this->questions->isAsking())->toBeTrue();

    ($this->answer)(new AlertAnswered('main', 1));
    expect($this->given)->toBe([])->and($this->questions->isAsking())->toBeTrue();

    $this->loop->turns();
    expect($this->given)->toBe([1])->and($this->questions->isAsking())->toBeFalse();
});

it('asks for a path with the name and the folder it was given', function (?string $chosen) {
    $this->questions->askPath('notes.txt', '/work', $this->take);
    expect([$this->request->name, $this->request->folder])->toBe(['notes.txt', '/work']);

    ($this->answer)(new SaveAnswered('main', $chosen));
    $this->loop->turns();
    expect($this->given)->toBe([$chosen])->and($this->questions->isAsking())->toBeFalse();
})->with(['a path' => '/work/other.txt', 'cancelled' => null]);

it('cancels by itself when there is no window to ask over', function () {
    $this->hasWindow = false;
    $this->questions->ask(new Question('Save?', '', ['Save', 'Cancel']), $this->take);
    $this->questions->ask(new Question('So it is.', '', ['OK']), $this->take);
    $this->questions->askPath('notes.txt', null, $this->take);

    expect($this->given)->toBe([1, 0, null])->and($this->questions->isAsking())->toBeFalse();
});
