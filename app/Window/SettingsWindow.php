<?php

namespace App\Window;

use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Toolkits\ToolkitBridgeRepository;
use Surface\Windowing\WindowingEngine;
use Voyager\Contracts\Core\FrameworkCore;

/**
 * The window of the app's settings, beside the main one. There is one at most.
 */
class SettingsWindow
{
    public function __construct(private readonly FrameworkCore $app) {}

    /**
     * Have Close Window in its own menu bar close it.
     */
    public function connect(): void
    {
        $this->app['signals']->listen(MenuItemClicked::class, function (MenuItemClicked $clicked): void {
            $navigator = $this->app->make(Navigator::class);

            if ($clicked->window === 'settings' && $clicked->id === 'standard.close-window' && $navigator->attached('settings')) {
                $navigator->kit('settings')->window()->close();
            }
        });
    }

    /**
     * Open it, or bring it forward when it is open.
     */
    public function open(): void
    {
        $navigator = $this->app->make(Navigator::class);

        if ($navigator->attached('settings')) {
            $navigator->kit('settings')->bringForward();

            return;
        }

        $window = WindowingEngine::bridge($this->app['config']->get('ui-toolkits.default'))?->window('settings');

        // Why a window did not open is in the log already: the toolkit says it.
        if (! $window instanceof MixedFunctionWindow || ! $window->open(new WindowOptions('Settings', 640, 420, resizable: false))) {
            return;
        }

        $kit = $this->app->make(ToolkitBridgeRepository::class)->forWindow($window)->kit($window);
        $kit->setAppearance($this->app->make(WindowLook::class)->chosen());
        $navigator->attach($kit);
        $navigator->go('/settings', window: 'settings');
    }
}
