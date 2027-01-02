<?php

use App\Text\Reporting\Extent;
use App\Text\Reporting\Format;
use App\Text\Reporting\Order;
use App\Text\Reporting\Report;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->left = $this->files->write("1\n2\n3\n4\n5\none <b> & two\n7\n8\n9\n10\n11\n12", 'left.txt');
    $this->right = $this->files->write("1\n2\n3\n4\n5\none <i> & two\n7\n8\n9\n10\n11\n12\nnew", 'right.txt');
    $this->report = fn (Format $format, Extent $extent, ?array $pairs = null) => new Report(
        new Order($pairs ?? [[$this->left, $this->right]], $this->files->at('report'), $format, $extent),
    )->text();
});

afterEach(fn () => $this->files->remove());

it('has as many lines as it is asked for, and says how many it leaves out', function () {
    $lines = fn (Extent $extent) => array_slice(explode("\n", trim(($this->report)(Format::TEXT, $extent))), 4);

    expect($lines(Extent::DIFFERENCES))->toBe(['      … 5 lines alike', '<      6  one <b> & two', '>      6  one <i> & two', '      … 6 lines alike', '>     13  new'])
        ->and($lines(Extent::CONTEXT)[0])->toBe('      … 2 lines alike')
        ->and(implode("\n", $lines(Extent::ALL)))->not->toContain('alike');
});

it('names the files and counts the differences', function () {
    expect(($this->report)(Format::TEXT, Extent::DIFFERENCES))->toStartWith("Left:  {$this->left}\nRight: {$this->right}\n")
        ->and(($this->report)(Format::TEXT, Extent::ALL, [[$this->left, $this->left]]))->toContain('The texts are the same.');
});

it('marks what differs in a page, in which a text can be nothing but text', function () {
    $page = ($this->report)(Format::HTML, Extent::ALL);

    expect($page)->toContain('one &lt;<mark class="important">b</mark>&gt; &amp; two')
        ->toContain('one &lt;<mark class="important">i</mark>&gt; &amp; two')
        ->not->toContain('<b>')->not->toContain('<i>')
        ->and($page)->toStartWith('<!DOCTYPE html>');
});

it('tells of a pair that cannot be read, and goes on with the others', function () {
    $text = ($this->report)(Format::TEXT, Extent::DIFFERENCES, [[$this->files->at('gone'), $this->right], [$this->left, $this->right]]);

    expect($text)->toContain('does not exist')->toContain('> ');
});

it('writes the report, or says why it could not', function () {
    $order = fn (string $path) => new Order([[$this->left, $this->right]], $path);

    expect(new Report($order($this->files->at('report.html')))->write())->toBeNull()
        ->and(file_get_contents($this->files->at('report.html')))->toContain('</html>')
        ->and(new Report($order($this->files->at('nowhere/report.html')))->write())->toContain('could not be saved');
});
