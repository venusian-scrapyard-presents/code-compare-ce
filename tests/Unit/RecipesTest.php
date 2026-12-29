<?php

/**
 * A manifest of the app: composer.json, or that of a recipe.
 *
 * @return array<string, mixed>
 */
function manifest(?string $recipe = null): array
{
    $file = is_null($recipe) ? 'composer.json' : "composer.{$recipe}.json";

    return json_decode(file_get_contents(dirname(__DIR__, 2)."/{$file}"), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * What a recipe has for its toolkit and its painter.
 *
 * @return list<string>
 */
function kitsOf(string $recipe): array
{
    return array_values(array_filter(array_keys(manifest($recipe)['require']), fn (string $package) => str_starts_with($package, 'jovian/')));
}

it('has the packages of each build, and Raven in none', function () {
    expect(kitsOf('macos'))->toBe(['jovian/topside-appkit', 'jovian/topside-mindbrix'])
        ->and(kitsOf('linux-gtk-gpu'))->toBe(['jovian/topside-blend2d', 'jovian/topside-gtk', 'jovian/topside-vulkan'])
        ->and(kitsOf('linux-gtk-cpu'))->toBe(['jovian/topside-blend2d', 'jovian/topside-gtk'])
        ->and(kitsOf('linux-qt-gpu'))->toBe(['jovian/topside-blend2d', 'jovian/topside-qt', 'jovian/topside-vulkan'])
        ->and(kitsOf('linux-qt-cpu'))->toBe(['jovian/topside-blend2d', 'jovian/topside-qt']);
});

it('differs from the other builds in its toolkit and its painter alone', function (string $recipe) {
    $shared = function (array $manifest): array {
        $manifest['require'] = array_filter($manifest['require'], fn (string $package) => ! str_starts_with($package, 'jovian/'), ARRAY_FILTER_USE_KEY);
        unset($manifest['repositories']);

        return $manifest;
    };

    expect($shared(manifest($recipe)))->toBe($shared(manifest('macos')));
})->with(['linux-gtk-gpu', 'linux-gtk-cpu', 'linux-qt-gpu', 'linux-qt-cpu']);

it('names the engines of each build, the same keys in all', function (string $recipe, string $toolkit, string $painter) {
    $engines = parse_ini_file(dirname(__DIR__, 2)."/.env.{$recipe}");

    expect(array_keys($engines))->toBe(['UI_TOOLKITS_DEFAULT_LIBRARY', 'DEFAULT_WINDOWING_ENGINE', 'DEFAULT_PAINTING_ENGINE', 'DEFAULT_IMAGES_ENGINE', 'PAINTING_TEXT_LIBRARY'])
        ->and($engines['UI_TOOLKITS_DEFAULT_LIBRARY'])->toBe($toolkit)
        ->and($engines['DEFAULT_WINDOWING_ENGINE'])->toBe($toolkit)
        ->and($engines['DEFAULT_PAINTING_ENGINE'])->toBe($painter)
        ->and(kitsOf($recipe))->toContain("jovian/topside-{$toolkit}", "jovian/topside-{$painter}", "jovian/topside-{$engines['DEFAULT_IMAGES_ENGINE']}", "jovian/topside-{$engines['PAINTING_TEXT_LIBRARY']}");
})->with([
    ['macos', 'appkit', 'mindbrix'],
    ['linux-gtk-gpu', 'gtk', 'vulkan'], ['linux-gtk-cpu', 'gtk', 'blend2d'],
    ['linux-qt-gpu', 'qt', 'vulkan'], ['linux-qt-cpu', 'qt', 'blend2d'],
]);
