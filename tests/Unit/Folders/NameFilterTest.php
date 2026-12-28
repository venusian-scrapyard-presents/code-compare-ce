<?php

use App\Folders\FilterVerdict;
use App\Folders\NameFilter;

/**
 * What a filter says of a file, judging each folder on the way down to it as the tree does.
 */
function judge(string $masks, string $path, bool $caseSensitive = false): FilterVerdict
{
    $filter = NameFilter::parse($masks);
    $verdict = $filter->ofBase();
    $names = explode('/', $path);
    $walked = [];

    foreach ($names as $depth => $name) {
        $walked[] = $name;
        $verdict = $depth === count($names) - 1
            ? $filter->ofFile(implode('/', $walked), $verdict, $caseSensitive)
            : $filter->ofFolder(implode('/', $walked), $verdict, $caseSensitive);
    }

    return $verdict;
}

function includes(string $masks, string $path, bool $caseSensitive = false): bool
{
    return judge($masks, $path, $caseSensitive) === FilterVerdict::INCLUDED;
}

it('includes and excludes files by mask', function (string $masks, string $path, bool $included) {
    expect(includes($masks, $path))->toBe($included);
})->with([
    'no masks' => ['', 'a.txt', true],
    'include match' => ['*.php', 'a.php', true],
    'include match deeper' => ['*.php', 'src/a.php', true],
    'include miss' => ['*.php', 'a.js', false],
    'any of several' => ['*.php;*.js', 'a.js', true],
    'exclude match' => ['-*.log', 'a.log', false],
    'exclude miss' => ['-*.log', 'a.txt', true],
    'exclude beats include' => ['a.*;-*.log', 'a.log', false],
    'file mask leaves folders alone' => ['-build', 'build/a.txt', true],
]);

it('includes and excludes folders by mask', function (string $masks, string $path, bool $included) {
    expect(includes($masks, $path))->toBe($included);
})->with([
    'in an included folder' => ['src/', 'src/a.php', true],
    'beneath an included folder' => ['src/', 'src/deep/a.php', true],
    'in an included folder further down' => ['src/', 'lib/src/a.php', true],
    'outside every included folder' => ['src/', 'lib/a.php', false],
    'in the base folder' => ['src/', 'a.php', false],
    'in an excluded folder' => ['-node_modules/', 'node_modules/a.js', false],
    'beneath an excluded folder' => ['-node_modules/', 'a/node_modules/b/c.js', false],
    'beside an excluded folder' => ['-node_modules/', 'src/a.js', true],
    'excluded folder in an included one' => ['src/;-cache/', 'src/cache/a', false],
    'folder and file masks together' => ['src/;*.php', 'src/a.js', false],
]);

it('says of a folder outside the included ones that it depends on what it holds', function () {
    $filter = NameFilter::parse('src/');

    expect($filter->ofFolder('lib', $filter->ofBase(), false))->toBe(FilterVerdict::DEPENDS)
        ->and($filter->ofFolder('src', $filter->ofBase(), false))->toBe(FilterVerdict::INCLUDED)
        ->and(NameFilter::parse('*.php')->ofBase())->toBe(FilterVerdict::INCLUDED);
});

it('understands the path forms', function (string $mask, string $path, bool $included) {
    expect(includes($mask, $path))->toBe($included);
})->with([
    ['p/f', 'p/f', true],
    ['p/f', 'x/p/f', true],
    ['p/f', 'p/x/f', false],
    ['p/f', 'xp/f', false],
    ['./f', 'f', true],
    ['./f', 'p/f', false],
    ['./p/f', 'p/f', true],
    ['./p/f', 'x/p/f', false],
    ['.../f', 'f', true],
    ['.../f', 'a/b/f', true],
    ['./p/.../f', 'p/f', true],
    ['./p/.../f', 'p/a/b/f', true],
    ['./p/.../f', 'x/p/f', false],
    ['./src/', 'src/a', true],
    ['./src/', 'lib/src/a', false],
]);

it('understands the wildcards', function (string $mask, string $name, bool $included) {
    expect(includes($mask, $name))->toBe($included);
})->with([
    ['f*e', 'file', true],
    ['f*e', 'fe', true],
    ['f?e', 'fie', true],
    ['f?e', 'fe', false],
    ['?.txt', 'é.txt', true],
    ['[az].c', 'a.c', true],
    ['[az].c', 'm.c', false],
    ['[a-z].c', 'm.c', true],
    ['[!a-c].c', 'm.c', true],
    ['[!a-c].c', 'b.c', false],
    ['[é].c', 'é.c', true],
    ['[a', '[a', true],
    ['a+(b)$.c', 'a+(b)$.c', true],
    ['*.*', 'Makefile', true],
    ['*.', 'Makefile', true],
    ['*.', 'a.txt', false],
    ['*.', '.env', true],
]);

it('never lets a wildcard cross a folder separator', function () {
    expect(includes('./a*f', 'a/f'))->toBeFalse()
        ->and(includes('./a?f', 'a/f'))->toBeFalse()
        ->and(includes('./a[!x]f', 'a/f'))->toBeFalse();
});

it('ignores letter case exactly where the pairing does', function () {
    expect(includes('*.PHP', 'a.php'))->toBeTrue()
        ->and(includes('*.PHP', 'a.php', caseSensitive: true))->toBeFalse();
});

it('matches a name in either Unicode form', function () {
    expect(includes("\u{E9}.txt", "e\u{301}.txt"))->toBeTrue();
});

it('matches names that are not valid text', function () {
    expect(includes('-*.log', "a\xFF.log"))->toBeFalse()
        ->and(includes('-*.log', "a\xFF.txt"))->toBeTrue();
});

it('leaves out the Finder’s own files unless they are named, and says so only then', function (string $text, string $masks, string $shown) {
    $filter = NameFilter::ofTyped($text);

    expect((string) $filter)->toBe($masks)
        ->and($filter->typed())->toBe($shown)
        ->and((string) NameFilter::ofTyped($filter->typed()))->toBe($masks);
})->with([
    'everything' => ['*.*', '-.DS_Store', '*.*'],
    'nothing typed' => ['  ', '-.DS_Store', '*.*'],
    'what is kept' => ['-.DS_Store', '-.DS_Store', '*.*'],
    'some files' => [' *.php; *.md ', '*.php;*.md;-.DS_Store', '*.php;*.md'],
    'all but some' => ['*.*;-*.log;-vendor/', '-*.log;-.DS_Store;-vendor/', '-*.log;-vendor/'],
    'the Finder’s files too' => ['*.*;.DS_Store', '*.*;.DS_Store', '*.*;.DS_Store'],
]);

it('says that a filter which was emptied leaves out nothing', function () {
    expect(NameFilter::parse('')->typed())->toBe('*.*;.DS_Store')
        ->and(includes('*.*;.DS_Store', '.DS_Store'))->toBeTrue();
});

it('splits one line into four lists and joins them again', function () {
    $filter = NameFilter::parse(' *.php ; -*.log;;src/; -node_modules/ ');

    expect($filter->includeFiles)->toBe(['*.php'])
        ->and($filter->excludeFiles)->toBe(['*.log'])
        ->and($filter->includeFolders)->toBe(['src'])
        ->and($filter->excludeFolders)->toBe(['node_modules'])
        ->and((string) $filter)->toBe('*.php;-*.log;src/;-node_modules/')
        ->and((string) NameFilter::parse((string) $filter))->toBe((string) $filter);
});
