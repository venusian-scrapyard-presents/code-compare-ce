<?php

namespace App\Window;

use App\Drawing\ColorSets;
use App\Drawing\Palette;
use App\Sessions\AppearanceChoice;
use App\Sessions\AppSettings;
use Surface\Contracts\Toolkits\Mail\Windows\WindowAppearanceChanged;
use Surface\Contracts\Windowing\Appearance;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\Core\FrameworkCore;

/**
 * Has the windows drawn as the user chose, and what the app draws itself in the colours that go with it.
 */
class WindowLook
{
    public function __construct(private readonly FrameworkCore $app) {}

    /**
     * Connect it. The main window takes its appearance from the config as it opens, so this comes before that.
     */
    public function connect(): void
    {
        $chosen = $this->chosen();
        $this->app['config']->set('ui-toolkits.window.appearance', $chosen->value);
        $this->showAs($chosen);

        $this->app['signals']->listen(WindowAppearanceChanged::class, function (WindowAppearanceChanged $changed): void {
            if ($changed->window === 'main') {
                $this->showAs($changed->shown);
            }
        });
    }

    /**
     * What a window is given.
     */
    public function chosen(): Appearance
    {
        return Appearance::from($this->app->make(AppSettings::class)->appearance()->value);
    }

    /**
     * Remember a choice, and show it in every window that is open.
     */
    public function choose(AppearanceChoice $choice): void
    {
        $this->app->make(AppSettings::class)->rememberAppearance($choice);
        $navigator = $this->app->make(Navigator::class);

        foreach (['main', 'settings'] as $window) {
            if ($navigator->attached($window)) {
                $navigator->kit($window)->setAppearance($this->chosen());
            }
        }

        $this->follow();
    }

    /**
     * Take the colours for what the main window is drawn as now. Its first view asks for this, so that it is
     * in the right ones from its first frame when the window is as the system is.
     */
    public function follow(): void
    {
        $navigator = $this->app->make(Navigator::class);

        if ($navigator->attached('main')) {
            $this->showAs($navigator->kit('main')->shownAppearance());
        }
    }

    private function showAs(Appearance $shown): void
    {
        $colors = $this->app->make(ColorSets::class)->for($shown);

        $this->app['config']->set('colors', $colors);
        $this->app->make(Palette::class)->take($colors);
    }
}
