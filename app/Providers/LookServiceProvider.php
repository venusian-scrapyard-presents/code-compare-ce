<?php

namespace App\Providers;

use App\Drawing\ColorSets;
use App\Drawing\Format;
use App\Drawing\Palette;
use App\Drawing\Shaders;
use App\Window\SettingsWindow;
use App\Window\WindowLook;
use App\Window\WindowPlaceKeeper;
use Surface\Contracts\Windowing\Appearance;
use Surface\Painting\Shading\ShaderSetRepository;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Core\Bootstrap\ProvisionDatabase;
use Voyager\NutsAndBolts\ServiceProvider;

/**
 * Makes the look of the toolkit in use config('toolkit'), and the colours in force config('colors'): those for
 * a light window until WindowLook knows what the window is drawn as.
 */
class LookServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->registerSingleton(Palette::class, fn ($app) => new Palette($app['config']->get('colors')));
        // Made when something is first written, which is once the window is there to ask how.
        $this->app->registerSingleton(Format::class, function ($app) {
            $window = $app->make(Navigator::class);
            $pattern = fn (string $fields) => $window->attached('main') ? $window->kit('main')->datePattern($fields) : null;

            return new Format(date: $pattern('yMMMdjms'), time: $pattern('jms'));
        });
        $this->callAfterResolving(ShaderSetRepository::class, static fn (ShaderSetRepository $sets) => $sets->register(Shaders::set()));
        $this->app->registerSingleton(WindowLook::class, fn ($app) => new WindowLook($app));
        $this->app->registerSingleton(WindowPlaceKeeper::class, fn ($app) => new WindowPlaceKeeper($app));
        $this->app->registerSingleton(SettingsWindow::class, fn ($app) => new SettingsWindow($app));
    }

    public function boot(): void
    {
        $config = $this->app['config'];
        $toolkits = (array) $config->get('toolkits', []);
        $look = $toolkits[(string) $config->get('ui-toolkits.default')] ?? [];

        // A toolkit with no file has the app's own colours, text of the usual size, and no icons.
        $look = array_replace_recursive([
            'colors' => [],
            'text' => ['interface' => 13.0, 'code' => 12.0, 'numbers' => 7.0],
            'sheet' => 'canvas',
            'scroll-bar' => 16,
            'toolbar' => ['height' => 40, 'width' => 42, 'text' => 10],
            'symbols' => [],
        ], $look);

        $config->set('toolkit', $look);
        $sets = new ColorSets($config->get('colors'), $look['colors']);
        $this->app->registerInstance(ColorSets::class, $sets);

        // The colours are those of the window config asks for, until what was chosen is known.
        $config->set('colors', $sets->for(Appearance::from($config->get('ui-toolkits.window.appearance'))));

        // A sketch shows what it shows as config says, whatever was chosen in the app.
        if ($this->app->isRocketRunning()) {
            return;
        }

        // What was chosen is in the database, and the window takes its appearance as it opens, which is later.
        $this->app['signals']->listen('bootstrapped: '.ProvisionDatabase::class, function (): void {
            $this->app->make(WindowLook::class)->connect();
            $this->app->make(WindowPlaceKeeper::class)->connect();
            $this->app->make(SettingsWindow::class)->connect();
        });
    }
}
