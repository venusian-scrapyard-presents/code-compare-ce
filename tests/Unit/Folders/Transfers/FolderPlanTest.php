<?php

use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\FolderPlan;
use App\Folders\Transfers\Item;
use App\Folders\Transfers\Structure;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;
    $this->out = $this->folders->folder('out');
    $this->plan = function (array $rows, Structure $structure = Structure::RELATIVE, ?string $folder = null, int $atATime = PHP_INT_MAX): FolderPlan {
        $tree = $this->folders->tree();
        $tree->openAll();
        $this->folders->readOn($tree);
        $selection = new Selection($tree);
        array_map(fn (string $row) => $selection->toggle(MemoryFolders::row($tree, $row), Side::LEFT), $rows);
        $plan = new FolderPlan($tree, $selection, Action::COPY, Side::LEFT, $folder ?? $this->out, $structure);

        while (! $plan->advance($atATime));

        return $plan;
    };
    $this->to = fn (FolderPlan $plan): array => array_map(fn (Item $item) => $item->to, $plan->items);

    // 10.txt, the folder Q with a file, and 30.txt, each in another folder.
    foreach (['A/B/10.txt', 'A/C/Q/20.txt', 'A/D/P/30.txt'] as $file) {
        $this->folders->write("left/{$file}", $file);
    }

    $this->three = ['A/B/10.txt', 'A/C/Q', 'A/D/P/30.txt'];
});

afterEach(fn () => $this->folders->remove());

it('lays the items out in each of the three ways', function (Structure $structure, array $to) {
    expect(($this->to)(($this->plan)($this->three, $structure)))->toBe($to);
})->with([
    'those apart' => [Structure::RELATIVE, ['B/10.txt', 'C/Q', 'C/Q/20.txt', 'D/P/30.txt']],
    'every folder' => [Structure::BASE, ['A/B/10.txt', 'A/C/Q', 'A/C/Q/20.txt', 'A/D/P/30.txt']],
    'none' => [Structure::NONE, ['10.txt', 'Q', 'Q/20.txt', '30.txt']],
]);

it('puts a single item right into the folder', function () {
    expect(($this->to)(($this->plan)(['A/D/P/30.txt'])))->toBe(['30.txt']);
});

it('comes to the same a few rows at a time', function () {
    expect(($this->to)(($this->plan)($this->three, atATime: 1)))->toBe(($this->to)(($this->plan)($this->three)));
});

it('counts what would be replaced, and what of that is newer', function () {
    $this->folders->write('out/10.txt', 'there', 2_000_000);
    $this->folders->write('out/30.txt', 'there', 500);
    $plan = ($this->plan)($this->three, Structure::NONE);

    expect([$plan->files, $plan->folders, $plan->replaced, $plan->newer])->toBe([3, 1, 2, 1])
        ->and($plan->items[0]->replaces->size)->toBe(5)
        ->and(array_filter(array_column($plan->items, 'problem')))->toBe([]);
});

it('says beforehand what cannot go', function () {
    $this->folders->write('left/E/10.txt', 'another');
    $this->folders->folder('out/30.txt');
    $plan = ($this->plan)([...$this->three, 'E/10.txt'], Structure::NONE);
    $problems = array_filter(array_combine(array_column($plan->items, 'from'), array_column($plan->items, 'problem')));

    expect($problems)->toBe([
        'A/D/P/30.txt' => 'There is a folder of this name in that folder.',
        'E/10.txt' => 'Another of the items goes to the same place.',
    ]);
});

it('puts no folder into itself', function () {
    $plan = ($this->plan)(['A/C'], folder: $this->folders->at('left/A/C/Q'));

    expect(array_unique(array_column($plan->items, 'problem')))->toBe(['The folder to put it in is inside this one.'])
        ->and(array_filter(array_column(($this->plan)(['A/C'], folder: $this->folders->at('left/A/B'))->items, 'problem')))->toBe([]);
});
