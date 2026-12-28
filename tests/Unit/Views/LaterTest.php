<?php

use App\Views\Later;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->loop = TurnedLoop::make();
    $this->view = new class
    {
        public array $did = [];
    };
    $this->later = new Later($this->view, $this->loop);
    $this->wait = function (float $seconds): void {
        $over = false;
        $this->loop->at($seconds, function () use (&$over) {
            $over = true;
        });
        $this->loop->until(function () use (&$over) {
            return $over;
        });
    };
});

it('does once what was put off many times under one name', function () {
    foreach (range(1, 5) as $time) {
        $this->later->once('render', 0.0, static fn (object $view) => $view->did[] = 'render');
    }

    expect($this->later->isDue('render'))->toBeTrue();
    ($this->wait)(0.02);

    expect($this->view->did)->toBe(['render'])->and($this->later->isDue('render'))->toBeFalse();
});

it('keeps what is put off under different names apart', function () {
    $this->later->once('render', 0.0, static fn (object $view) => $view->did[] = 'render');
    $this->later->once('count', 0.0, static fn (object $view) => $view->did[] = 'count');
    ($this->wait)(0.02);

    expect($this->view->did)->toBe(['render', 'count']);
});

it('counts the time from now when something is put off anew', function () {
    $this->later->anew('tell', 0.04, static fn (object $view) => $view->did[] = 'first');
    ($this->wait)(0.02);
    $this->later->anew('tell', 0.04, static fn (object $view) => $view->did[] = 'second');
    ($this->wait)(0.03);
    expect($this->view->did)->toBe([]);

    ($this->wait)(0.03);
    expect($this->view->did)->toBe(['second']);
});

it('lets the same be put off again from within its work', function () {
    $later = $this->later;
    $this->view->later = $later;
    $later->once('blink', 0.0, static function (object $view): void {
        $view->did[] = 'blink';
        $view->later->once('blink', 0.0, static fn (object $view) => $view->did[] = 'again');
    });
    ($this->wait)(0.03);

    expect($this->view->did)->toBe(['blink', 'again']);
});

it('does nothing of what was cancelled', function () {
    $this->later->once('render', 0.0, static fn (object $view) => $view->did[] = 'render');
    $this->later->once('count', 0.0, static fn (object $view) => $view->did[] = 'count');
    $this->later->cancel('render');
    ($this->wait)(0.02);
    expect($this->view->did)->toBe(['count']);

    $this->later->once('render', 0.0, static fn (object $view) => $view->did[] = 'render');
    $this->later->cancelAll();
    ($this->wait)(0.02);
    expect($this->view->did)->toBe(['count']);
});

it('neither keeps a view that was let go of nor does its work', function () {
    $did = new ArrayObject;
    $view = new class($did)
    {
        public function __construct(public ArrayObject $did) {}
    };
    $weak = WeakReference::create($view);
    $later = new Later($view, $this->loop);
    $later->once('render', 0.01, static fn (object $view) => $view->did[] = 'render');

    unset($view);
    ($this->wait)(0.03);

    expect($weak->get())->toBeNull()->and($did->count())->toBe(0);
});
