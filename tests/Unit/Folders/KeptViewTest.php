<?php

use App\Folders\KeptView;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $this->folders = new MemoryFolders(['src' => ['deep' => ['a' => '1', 'b' => '1'], 'c' => '1'], 'd' => '1'], ['d' => '1']);
    $this->tree = $this->folders->readTree();
    $this->tree->openAll();
    $this->folders->finish($this->tree);
    $this->selection = new Selection($this->tree);
    $this->row = fn (string $name): ?Row => MemoryFolders::row($this->tree, $name);

    // Read all of it again, and put the view back until nothing more has to be read for that.
    $this->readAgain = function (KeptView $kept): void {
        $this->tree->refresh();
        $this->folders->finish($this->tree);

        while ($kept->restore()) {
            $this->folders->finish($this->tree);
        }
    };
});

it('keeps what is selected and open when a folder goes to the other side', function () {
    $this->selection->select(($this->row)('d'), Side::LEFT);
    $this->selection->toggle(($this->row)('src/deep/a'), Side::LEFT);
    $kept = new KeptView($this->tree, $this->selection);
    $this->folders->right['src'] = $this->folders->left['src'];
    unset($this->folders->left['src']);
    ($this->readAgain)($kept);

    expect(MemoryFolders::shown($this->tree))->toBe(['src', '  deep', '    a', '    b', '  c', 'd'])
        ->and($this->selection->rows())->toEqualCanonicalizing([($this->row)('d'), ($this->row)('src/deep/a')])
        ->and($this->selection->has(($this->row)('src/deep/a'), Side::RIGHT))->toBeFalse()
        ->and($this->selection->current())->toBe(($this->row)('src/deep/a'));
});

it('keeps it when a folder appears on the other side', function () {
    $this->tree->close(($this->row)('src/deep'));
    $this->selection->select(($this->row)('src'));
    $this->selection->toggle(($this->row)('src/c'), Side::LEFT);
    $kept = new KeptView($this->tree, $this->selection);
    $this->folders->right['src'] = $this->folders->left['src'];
    ($this->readAgain)($kept);

    expect(MemoryFolders::shown($this->tree))->toBe(['src', '  deep', '  c', 'd'])
        ->and($this->selection->rows())->toEqualCanonicalizing([($this->row)('src'), ($this->row)('src/c')]);
});

it('forgets rows that are not there any more', function () {
    $this->selection->select(($this->row)('src/c'));
    $this->selection->toggle(($this->row)('d'));
    $kept = new KeptView($this->tree, $this->selection);
    unset($this->folders->left['src']['c']);
    $this->folders->left['d'] = $this->folders->right['d'] = ['x' => '1'];
    ($this->readAgain)($kept);

    expect($this->selection->rows())->toBe([]);
});

it('adds nothing to what has been selected meanwhile, and opens nothing that was closed', function () {
    $this->selection->select(($this->row)('src/c'), Side::LEFT);
    $kept = new KeptView($this->tree, $this->selection);
    $this->selection->select(($this->row)('d'), Side::RIGHT);
    $this->tree->close(($this->row)('src/deep'));
    $this->folders->left['e'] = '1';
    ($this->readAgain)($kept);

    expect($this->selection->rows())->toBe([($this->row)('d')])
        ->and(($this->row)('src/deep')->isOpen)->toBeFalse();
});
