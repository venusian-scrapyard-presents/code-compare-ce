<?php

use App\Window\WindowQuestions;
use App\Workspace\Question;
use Surface\Contracts\Toolkits\Dialogs\Alert;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Navigation\Navigator;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $kit = Mockery::mock(Kit::class);
    $kit->shouldReceive('alert')->andReturnUsing(function (Alert $alert): void {
        $this->alert = $alert;
    });
    $navigator = Mockery::mock(Navigator::class);
    $navigator->shouldReceive('attached')->andReturn(true);
    $navigator->shouldReceive('kit')->andReturn($kit);
    $this->questions = new WindowQuestions($navigator, $this->app->get('event-loop'));
});

afterEach(function () {
    StoredApp::end($this);
});

it('says which answer cancels and which loses something', function (Question $question, int $cancel, int $destructive) {
    $this->questions->ask($question, fn () => null);

    expect([$this->alert->buttons, $this->alert->default, $this->alert->cancel, $this->alert->destructive])
        ->toBe([$question->answers, 0, $cancel, $destructive]);
})->with([
    'both' => [fn () => new Question('Save?', '', ['Save', 'Cancel', 'Discard'], loses: 'Discard'), 1, 2],
    'neither' => [fn () => new Question('So it is.', '', ['OK']), -1, -1],
]);
