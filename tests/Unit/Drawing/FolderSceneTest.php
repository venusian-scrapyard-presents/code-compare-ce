<?php

use App\Drawing\Expander;
use App\Drawing\FolderLayout;
use App\Drawing\FolderPainter;
use App\Drawing\FolderScene;
use App\Drawing\Format;
use App\Drawing\Palette;
use App\Folders\ContentResult;
use App\Folders\ReadError;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\SortOrder;
use App\Sessions\Columns;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Drawing\CommandDump;
use Tests\Fixtures\DrawnTexts;
use Tests\Fixtures\FixedLine;
use Tests\Fixtures\MemoryFolders;

// Fifty files on both sides, in panes of 500 points with ten rows of 20 points showing.
beforeEach(function () {
    $files = [];

    foreach (range(1, 50) as $number) {
        $files["file{$number}"] = '1';
    }

    $this->tree = new MemoryFolders($files, $files)->readTree();
    $this->selection = new Selection($this->tree);
    $this->row = fn (int $position): Row => $this->tree->visible($position, 1)[0];
    $this->scene = fn (float $top = 0.0, mixed ...$with) => FolderScene::of(
        new FolderLayout(1026.0, 222.0, top: $top), $this->tree, $this->selection, true, new Format('en_US', new DateTimeZone('UTC')), ...$with,
    );
    $this->painter = new FolderPainter(new Palette(require dirname(__DIR__, 3).'/config/colors.php'), FixedLine::lettering());
    $this->dump = function (object $drawing): string {
        $drawing->commands->play($dump = new CommandDump);

        return (string) $dump;
    };
});

it('holds only the rows that show', function () {
    expect(array_keys(($this->scene)()->rows))->toBe(range(0, 9))
        ->and(array_keys(($this->scene)(20.5)->rows))->toBe(range(20, 30))
        ->and(array_keys(($this->scene)(45.0)->rows))->toBe(range(45, 49))
        ->and(($this->scene)(20.0)->rows[20]->left->name)->toBe('file21');
});

it('is the same scene while nothing changes, and another once anything looks otherwise', function () {
    $before = ($this->scene)();
    expect(($this->scene)() == $before)->toBeTrue()
        ->and(($this->scene)(1.0) == $before)->toBeFalse()
        ->and(($this->scene)(0.0, messages: ['Gone', null]) == $before)->toBeFalse()
        ->and(($this->scene)(0.0, dropSide: Side::LEFT) == $before)->toBeFalse();

    $this->selection->select(($this->row)(3), Side::LEFT);
    $selected = ($this->scene)();

    expect($selected == $before)->toBeFalse()
        ->and($selected->rows[3] == $before->rows[3])->toBeFalse()
        ->and($selected->rows[2] == $before->rows[2])->toBeTrue();
});

it('draws nothing while nothing changes, and then all of it', function () {
    $whole = ($this->dump)($this->painter->draw(($this->scene)()));
    expect($this->painter->draw(($this->scene)()))->toBeNull();

    $this->selection->select(($this->row)(3), Side::LEFT);
    $selected = ($this->dump)($this->painter->draw(($this->scene)()));

    expect($selected)->toContain(sprintf('%08X', 0xFF9CC9FB))
        ->and($whole)->not->toContain(sprintf('%08X', 0xFF9CC9FB))
        ->and(substr_count($selected, "\n"))->toBeGreaterThanOrEqual(substr_count($whole, "\n"));

    // What shows may be lost, and then it is drawn though the scene is the same.
    expect(($this->dump)($this->painter->draw(($this->scene)(), whole: true)))->toBe($selected);
});

it('covers the whole of a row on a canvas of an odd width', function () {
    $drawing = $this->painter->draw(FolderScene::of(new FolderLayout(1027.0, 222.0), $this->tree, $this->selection, true, new Format));

    // The right pane begins at 526 and has a point more than the left one.
    expect(($this->dump)($drawing))->toContain('526 22 501 20');
});

it('draws a pane too narrow for anything', function () {
    $scene = FolderScene::of(new FolderLayout(20.0, 10.0), $this->tree, $this->selection, true, new Format);

    expect($this->painter->draw($scene))->not->toBeNull();
});

it('has a tooltip with the whole text of each cell that is cut off', function () {
    // A letter is 10 points wide, and a name has room for 11 of them.
    $long = 'a-name-that-is-longer-than-its-column';
    $this->tree = new MemoryFolders([$long => '1', 'short' => '1'], ['short' => '1'])->readTree();
    $this->selection = new Selection($this->tree);
    $layout = new FolderLayout(1026.0, 222.0, new Columns(modifiedWidth: 300, sizeWidth: 40));
    $scene = FolderScene::of($layout, $this->tree, $this->selection, true, new Format('en_US', new DateTimeZone('UTC')));
    $tooltips = $scene->tooltips(FixedLine::lettering());

    expect($tooltips)->toHaveCount(1)
        ->and($tooltips[0]->text)->toBe($long)
        ->and($tooltips[0]->rect)->toEqual(new Rect(0.0, 22.0, 160.0, 20.0));
});

it('draws a row anew when its contents begin to be compared, and has a tooltip on its result', function () {
    $busy = [];
    $isBusy = function (Row $row) use (&$busy): bool {
        return in_array($row->name(), $busy, true);
    };
    $scene = fn () => ($this->scene)(0.0, isBusy: $isBusy, noteOn: fn (Row $row) => $row->name() === 'file2' ? 'Why' : null);
    $before = $scene();
    $busy = ['file2', 'file4'];
    $during = $scene();

    expect(array_keys(array_filter($during->rows, fn ($look, int $at) => $look != $before->rows[$at], ARRAY_FILTER_USE_BOTH)))->toBe([1, 3])
        ->and($during->tooltips(FixedLine::lettering(1.0)))->toBe([])
        ->and($before->tooltips(FixedLine::lettering(1.0)))->toEqual([new CanvasTooltip(new Rect(500.0, 42.0, 26.0, 20.0), 'Why')]);
});

it('says in a tooltip why a folder could not be opened', function () {
    $this->tree = new MemoryFolders(['bad' => ReadError::NOT_READABLE], ['bad' => []])->readTree();
    $this->selection = new Selection($this->tree);
    $tooltips = ($this->scene)()->tooltips(FixedLine::lettering(1.0));

    expect($tooltips)->toHaveCount(1)
        ->and($tooltips[0]->text)->toBe("bad\nThe folder could not be opened.");
});

it('has tooltips only where cells show, and never two over each other', function () {
    $tooltips = ($this->scene)(20.5)->tooltips(FixedLine::lettering(100.0));
    $right = fn (Rect $rect) => $rect->x + $rect->width;
    $bottom = fn (Rect $rect) => $rect->y + $rect->height;

    foreach ($tooltips as $index => $one) {
        expect($one->rect->y)->toBeGreaterThanOrEqual(22.0)
            ->and($bottom($one->rect))->toBeLessThanOrEqual(222.0);

        foreach (array_slice($tooltips, $index + 1) as $other) {
            $isApart = $right($one->rect) <= $other->rect->x || $right($other->rect) <= $one->rect->x
                || $bottom($one->rect) <= $other->rect->y || $bottom($other->rect) <= $one->rect->y;
            expect($isApart)->toBeTrue();
        }
    }

    expect($tooltips)->toHaveCount(11 * 6);
});

it('tints the pane that a dragged folder is over', function (Side $side, string $pane) {
    $color = sprintf('%08X', new Palette(require dirname(__DIR__, 3).'/config/colors.php')->color('drop'));
    $lines = preg_grep("/{$color}/i", explode("\n", ($this->dump)($this->painter->draw(($this->scene)(0.0, dropSide: $side)))));

    expect($lines)->toHaveCount(1)
        ->and(array_last($lines))->toContain($pane)
        ->and(($this->dump)($this->painter->draw(($this->scene)())))->not->toMatch("/{$color}/i");
})->with([[Side::LEFT, '0 22 500 200'], [Side::RIGHT, '526 22 500 200']]);

it('writes what a pane says in place of rows, in that pane', function () {
    $texts = DrawnTexts::in($this->painter->draw(new FolderScene(new FolderLayout(1026.0, 222.0), new SortOrder, messages: [null, 'Drop a folder here'])));
    $said = array_values(array_filter($texts, fn (array $text) => $text[0] === 'Drop a folder here'));

    // 180 points of text in the middle of the 500 that begin at 526.
    expect($said)->toHaveCount(1)->and($said[0][1])->toBe(686.0);
});

it('draws the result of a comparison and the expander of a folder in their rows', function () {
    $this->tree = new MemoryFolders(['src' => ['a' => '1'], 'b' => '1'], ['src' => ['a' => '1'], 'b' => '1'])->readTree();
    $this->selection = new Selection($this->tree);
    $strokes = fn () => preg_match_all('/^\s*stroke /m', ($this->dump)($this->painter->draw(($this->scene)(), whole: true)));
    $before = $strokes();
    $this->tree->record(MemoryFolders::row($this->tree, 'b'), ContentResult::BINARY_DIFFERENT);

    // The two strokes of the sign for a difference come on top.
    expect($strokes())->toBe($before + 2)
        ->and(($this->scene)()->rows[0]->left->expander)->toBe(Expander::CLOSED);
});
