<?php

use App\Drawing\DetailsPainter;
use App\Drawing\DetailsScene;
use App\Drawing\Palette;
use App\Drawing\TextLayout;
use App\Drawing\TextPainter;
use App\Drawing\TextScene;
use App\Drawing\ThumbnailLayout;
use App\Drawing\ThumbnailPainter;
use App\Drawing\ThumbnailScene;
use App\Text\Editing\Position;
use App\Text\Side;
use App\Text\Viewing\CopyButtons;
use App\Text\Viewing\CopyMark;
use App\Text\Viewing\Differences;
use App\Text\Viewing\Selection;
use App\Text\Viewing\VisibleRows;
use Surface\Drawing\CommandDump;
use Tests\Fixtures\DrawnTexts;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\FixedLine;

/*
 * What editing adds to the text view: the change bar, the copy buttons, the edit state in the thumbnail,
 * and the details of the caret's row.
 */

beforeEach(function () {
    $this->palette = new Palette(require dirname(__DIR__, 3).'/config/colors.php');
    $this->painter = new TextPainter($this->palette, FixedLine::lettering(), FixedLine::lettering(4.0));
    $this->details = new DetailsPainter($this->palette, FixedLine::lettering(), FixedLine::lettering(4.0));
    $this->scene = function (object $editing): TextScene {
        $differences = new Differences($editing->comparison);
        $rows = VisibleRows::all(count($editing->comparison));
        $selection = new Selection;

        return TextScene::of(
            new TextLayout(1003.0, 160.0, rowHeight: 16.0, hasNumbers: false),
            $editing->comparison, $rows, $differences, $selection, $this->painter->ruler,
            editing: $editing, buttons: new CopyButtons($editing->comparison, $differences, $rows, $selection),
        );
    };
    $this->detailsOf = fn (object $editing, int $row, float $across = 0.0) => DetailsScene::of(
        500.0, 48.0, $across, $editing->comparison, new Differences($editing->comparison), $row,
    );
    $this->colors = function (object $drawing): string {
        $drawing->commands->play($dump = new CommandDump);

        return strtoupper((string) $dump);
    };
});

it('shows which lines were edited, and which of those are saved', function () {
    $folder = sys_get_temp_dir().'/codecompare-'.bin2hex(random_bytes(6));
    mkdir($folder);
    $editing = EditedPairs::aligned(['a|a', 'b|b', 'c|c']);
    $editing->insert(Side::LEFT, Position::inLine(0), 'x');
    $changes = fn () => array_map(fn (object $look) => [$look->left->change, $look->right->change], array_values(($this->scene)($editing)->rows));
    expect($changes())->toBe([['line-edited', null], [null, null], [null, null]]);

    $editing->saveAs(Side::LEFT, "{$folder}/a.txt");
    $editing->insert(Side::LEFT, Position::inLine(1), 'y');
    expect($changes())->toBe([['line-saved', null], ['line-edited', null], [null, null]]);

    $scene = new ThumbnailScene($layout = new ThumbnailLayout(114.0, 3), edits: ThumbnailScene::editsOf($layout, $editing));
    expect($scene->edits)->toBe([[0, 1, 'line-saved'], [1, 1, 'line-edited']])
        ->and(($this->colors)(new ThumbnailPainter($this->palette)->draw($scene)))->toContain('FFE96C')->toContain('A8F59C');

    unlink("{$folder}/a.txt");
    rmdir($folder);
});

it('shows a point of the thumbnail as edited before it shows it as saved, and nothing before any edit', function () {
    $editing = EditedPairs::aligned(array_fill(0, 200, 'a|a'));
    $layout = new ThumbnailLayout(114.0, 200);
    expect(ThumbnailScene::editsOf($layout, $editing))->toBe([]);

    $editing->insert(Side::RIGHT, Position::inLine(11), 'x');
    $editing->insert(Side::LEFT, Position::inLine(12), 'x');
    expect(ThumbnailScene::editsOf($layout, $editing))->toBe([[5, 2, 'line-edited']]);
});

it('has a button on the first row of each section, on both sides', function () {
    $rows = array_values(($this->scene)(EditedPairs::aligned(['a|a', 'b|c', 'd|e', 'f|f', '~|g']))->rows);

    expect(array_map(fn (object $look) => $look->left->button, $rows))->toBe([null, CopyMark::COPY, null, null, CopyMark::REMOVE])
        ->and(array_map(fn (object $look) => $look->right->button, $rows))->toBe([null, CopyMark::COPY, null, null, CopyMark::COPY]);
});

it('draws an arrow in one colour and what is taken out in another', function () {
    expect(($this->colors)($this->painter->draw(($this->scene)(EditedPairs::aligned(['b|c'])))))
        ->toContain('FFD21F')->not->toContain('D70015')
        ->and(($this->colors)($this->painter->draw(($this->scene)(EditedPairs::aligned(['a|a', '~|c'])))))
        ->toContain('FFD21F')->toContain('D70015');
});

it('tells a point on the buttons from the rest of the gutter', function () {
    $layout = new TextLayout(1003.0, 300.0);

    expect($layout->at(5.0, 5.0)->isOnButtons)->toBeTrue()
        ->and($layout->at(12.0, 5.0)->isOnButtons)->toBeFalse()
        ->and($layout->at(506.0, 5.0)->isOnButtons)->toBeTrue()
        ->and($layout->at(400.0, 5.0)->isOnButtons)->toBeFalse()
        ->and($layout->at(501.0, 5.0)->isOnButtons)->toBeFalse();
});

it('has the two lines of a row from the same place, coloured as in the panes, with every space marked', function () {
    $drawn = DrawnTexts::in($this->details->draw(($this->detailsOf)(EditedPairs::aligned(['total = 1;|total = 2;', 'x|x']), 0)));

    // Characters are 10 points wide and begin 16 across.
    expect(array_filter($drawn, fn (array $text) => $text[0] === 'total ='))->toHaveCount(2)
        ->and($drawn)->toContain(['1', 96.0, '#FF0000'], ['2', 96.0, '#FF0000'], ['· ·', 66.0, '#C3C3C3'], ['¶', 116.0, '#C3C3C3']);
});

it('leaves a line empty where the side has none, and scrolls both together', function () {
    $editing = EditedPairs::aligned(['only|~', "\tab|\tac"]);
    $scene = ($this->detailsOf)($editing, 0);
    expect($scene->left->text)->toBe('only')
        ->and($scene->right->text)->toBeNull()
        ->and(array_column(DrawnTexts::in($this->details->draw($scene)), 0))->toContain('only');

    $drawn = DrawnTexts::in($this->details->draw(($this->detailsOf)($editing, 1, 40.0)));
    expect($drawn)->toContain(['a', 56.0, '#000000'], ['b', 66.0, '#FF0000'], ['c', 66.0, '#FF0000']);
});

it('draws the details once while nothing in them changes', function () {
    $editing = EditedPairs::aligned(['a|b']);
    $this->details->draw(($this->detailsOf)($editing, 0));

    expect($this->details->draw(($this->detailsOf)($editing, 0)))->toBeNull()
        ->and($this->details->draw(($this->detailsOf)($editing, 0), whole: true))->not->toBeNull()
        ->and($this->details->height)->toBe(48.0);
});
