<?php

namespace App\Providers;

use App\Drawing\ColorSets;
use App\Drawing\Palette;
use App\Window\SettingsWindow;
use App\Window\WindowLook;
use Surface\Contracts\Windowing\Appearance;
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
        $this->app->registerSingleton(WindowLook::class, fn ($app) => new WindowLook($app));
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
            'scroll-bar' => 16,
            'toolbar' => ['height' => 40, 'width' => 42, 'text' => 10],
            'symbols' => [],
        ], $look);

        $config->set('toolkit', $look);
        $sets = new ColorSets($config->get('colors'), $look['colors']);
        $this->app->registerInstance(ColorSets::class, $sets);
        $config->set('colors', $sets->for(Appearance::LIGHT));

        // A sketch shows what it shows as config says, whatever was chosen in the app.
        if ($this->app->isRocketRunning()) {
            return;
        }

        // What was chosen is in the database, and the window takes its appearance as it opens, which is later.
        $this->app['signals']->listen('bootstrapped: '.ProvisionDatabase::class, function (): void {
            $this->app->make(WindowLook::class)->connect();
            $this->app->make(SettingsWindow::class)->connect();
        });
    }
}
