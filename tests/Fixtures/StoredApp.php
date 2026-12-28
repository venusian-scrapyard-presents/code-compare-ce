<?php

namespace Tests\Fixtures;

use Closure;
use Voyager\Contracts\Console\Kernel;
use Voyager\Core\Bootstrap\HandleExceptions;
use Voyager\Core\Bootstrap\ProvisionDatabase;
use Voyager\Core\RenderedInstance;
use Voyager\Vessel\ControlPanel;

/**
 * The app with its providers booted and no window, on a migrated database that is only in memory, and with
 * folders for unsaved text and for backups that are not the user's.
 */
class StoredApp
{
    /**
     * @param  (Closure(RenderedInstance): void)|null  $before  Something to do before the database is there,
     *                                                          which is when the app looks at what it has stored.
     */
    public static function boot(?Closure $before = null): RenderedInstance
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        $app['config']->set('database.default', 'memory');
        $app['config']->set('database.connections.memory', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('recovery.folder', sys_get_temp_dir().'/codecompare-recovery-'.bin2hex(random_bytes(8)));
        $app['config']->set('backups.folder', sys_get_temp_dir().'/codecompare-backups-'.bin2hex(random_bytes(8)));
        is_null($before) || $before($app);
        $app->bootstrapWith([ProvisionDatabase::class]);

        return $app;
    }

    public static function end(object $test): void
    {
        HandleExceptions::flushState($test);
        ControlPanel::setInstance(null);
    }
}
