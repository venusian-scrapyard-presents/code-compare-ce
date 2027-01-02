<?php

namespace App\Providers;

use App\Text\Keeping\PrivateCopy;
use App\Text\Recovery\RecordStore;
use App\Workspace\Questions;
use App\Workspace\RecordKeeper;
use App\Workspace\Recovery;
use App\Workspace\UnsavedText;
use App\Workspace\Workspace;
use Voyager\Core\Bootstrap\ProvisionDatabase;
use Voyager\NutsAndBolts\ServiceProvider;

/**
 * Has unsaved text written down while it is edited, and what an earlier run left behind looked for before
 * the window opens.
 */
class RecoveryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->registerSingleton(RecordStore::class, fn ($app) => new RecordStore($app['config']->get('recovery.folder')));
        $this->app->registerSingleton(RecordKeeper::class, fn ($app) => new RecordKeeper(
            $app->make(Workspace::class), $app->get('event-loop'), $app->make(RecordStore::class), (float) $app['config']->get('recovery.every'),
        ));
        $this->app->registerSingleton(Recovery::class, fn ($app) => new Recovery(
            $app->make(Workspace::class), $app->make(Questions::class), $app->make(RecordStore::class), $app->make(RecordKeeper::class),
        ));
    }

    public function boot(): void
    {
        // A sketch edits files of its own, which are nobody's work.
        if ($this->app->isRocketRunning()) {
            return;
        }

        $this->app['signals']->listen('bootstrapped: '.ProvisionDatabase::class, function (): void {
            $this->app->make(UnsavedText::class)->onDiscard($this->app->make(RecordKeeper::class)->discarded(...));
            $this->app->make(Recovery::class)->start();
            PrivateCopy::sweep(time());
        });
    }
}
