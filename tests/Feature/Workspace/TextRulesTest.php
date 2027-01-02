<?php

use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use App\Sessions\TextSettings;
use App\Text\Alignment\AlignmentMode;
use App\Text\Importance;
use App\Text\Settings;
use App\Text\Side;
use App\Workspace\TextDialog;
use App\Workspace\TextRules;
use Tests\Fixtures\AnsweredTextQuestion;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->it = new OpenTexts;
    $this->question = new AnsweredTextQuestion;
    $this->settings = new AppSettings;
    $this->rules = new TextRules($this->it->workspace, $this->question, $this->it->questions, $this->settings);
});

afterEach(function () {
    $this->it->files->remove();
    StoredApp::end($this);
});

it('compares the texts by other rules, as they are now', function () {
    $tab = $this->it->open("a\nif:\n    b\n", "a\nif:\n  b\n");
    $this->it->type($tab, Side::LEFT, 'x');
    expect($tab->content->sections)->toBe([1, 1]);

    $this->rules->ask($tab);
    expect($this->question->asked)->toBe([TextDialog::RULES])->and($this->question->form->losesHistory)->toBeTrue();

    $this->question->form->weigh(leadingWhitespace: true);
    $this->question->answer(true);
    $this->it->loop->turns(6);

    expect($tab->content->sections)->toBe([2, 0])
        ->and($tab->content->editing->comparison->left->text())->toBe("xa\nif:\n    b\n")
        ->and($tab->content->editing->comparison->settings->importance->leadingWhitespace)->toBeTrue()
        ->and($tab->content->editing->canUndo())->toBeFalse();

    // They are remembered with the two files, and new comparisons are as they were.
    expect(new Sessions()->recent(SessionKind::TEXT)[0]->settings->comparison->importance->leadingWhitespace)->toBeTrue()
        ->and($this->settings->textRules())->toEqual(new Settings);
});

it('does nothing when the rules are the same or the user cancels', function () {
    $tab = $this->it->open('a', 'b');

    foreach ([true, false] as $agreed) {
        $this->rules->ask($tab);
        $agreed || $this->question->form->weigh(caseSensitive: false);
        $this->question->answer($agreed);
        expect($tab->content->isBusy())->toBeFalse()->and($tab->content->session->settings->comparison)->toEqual(new Settings);
    }

    expect($this->question->form->losesHistory)->toBeFalse();
});

it('gives the rules to new comparisons when told to, wherever they are opened from', function () {
    $tab = $this->it->open('a', 'b');
    $workspace = $this->it->workspace;
    $this->rules->ask($tab);
    $this->question->form->change(alignment: AlignmentMode::PATIENCE, compareLineEndings: true);
    $this->question->form->weigh(trailingWhitespace: true);
    $this->question->form->isForNew = true;
    $this->question->answer(true);

    $rules = new Settings(new Importance(trailingWhitespace: true), compareLineEndings: true, alignment: AlignmentMode::PATIENCE);
    expect(new AppSettings()->textRules())->toEqual($rules)
        ->and($workspace->textSession('/a', '/b')->settings)->toEqual(new TextSettings($rules));

    $folders = $workspace->start(Session::folders(dirname($tab->content->path(Side::LEFT)), dirname($tab->content->path(Side::RIGHT))));
    $this->it->folders->follow($folders);
    $this->it->loop->turns(6);
    $workspace->close($tab);
    $row = $folders->content->tree->root->children[0];
    expect($workspace->openRow($folders, $row)->content->session->settings->comparison)->toEqual($rules);
});

it('does not take along whether unimportant differences are shown', function () {
    $this->settings->rememberTextRules(new Settings(compareLineEndings: true, ignoreUnimportant: true));

    expect($this->settings->textRules())->toEqual(new Settings(compareLineEndings: true));
});

it('goes back to the rules before when nothing came of the new ones', function () {
    $tab = $this->it->open("a\n", "b\n");
    $this->it->pool->isBroken = true;
    $this->rules->ask($tab);
    $this->question->form->change(alignment: AlignmentMode::MYERS);
    $this->question->answer(true);
    $this->it->loop->turns(6);

    expect($tab->content->notice)->toBe('The files could not be compared: The worker died.')
        ->and($tab->content->session->settings->comparison->alignment)->toBe(AlignmentMode::STANDARD)
        ->and($tab->content->isBusy())->toBeFalse()
        ->and($tab->content->editing->comparison->left->text())->toBe("a\n");
});

it('reads files again that could not be read, by the new rules', function () {
    $tab = $this->it->workspace->start(Session::text($this->it->files->write('a', 'a.txt'), $this->it->files->at('gone.txt')));
    $this->it->read($tab);
    expect($tab->content->editing)->toBeNull();

    $this->it->files->write('b', 'gone.txt');
    $this->rules->ask($tab);
    $this->question->form->change(compareLineEndings: true);
    $this->question->answer(true);
    $this->it->loop->turns(6);

    expect($tab->content->editing->comparison->settings->compareLineEndings)->toBeTrue();
});

it('takes rules for a comparison with no files yet', function () {
    $tab = $this->it->workspace->start($this->it->workspace->textSession('', ''));
    $this->rules->ask($tab);
    $this->question->form->weigh(caseSensitive: false);
    $this->question->answer(true);

    expect($tab->content->isBusy())->toBeFalse()
        ->and($tab->content->session->settings->comparison->importance->caseSensitive)->toBeFalse();
});
