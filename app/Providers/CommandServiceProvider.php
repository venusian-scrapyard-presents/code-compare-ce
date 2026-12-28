<?php

namespace App\Providers;

use App\Commands\AppCommands;
use App\Commands\FolderCommands;
use App\Commands\HomeCommands;
use App\Commands\Registry;
use App\Commands\SettingsCommands;
use App\Commands\TabCommands;
use App\Commands\TextCommands;
use App\Commands\TextEditCommands;
use App\Commands\TextFileCommands;
use App\Commands\Toolbar;
use App\Commands\UnavailableCommands;
use App\Folders\Deletion\Task as DeletionTask;
use App\Folders\Settings;
use App\Folders\Transfers\Task;
use App\Gigs\AlignText;
use App\Gigs\CompareContents;
use App\Gigs\DeleteItem;
use App\Gigs\ReadFolder;
use App\Gigs\ReadPair;
use App\Gigs\RecoverPair;
use App\Gigs\ReloadSide;
use App\Gigs\RemoveEmptyFolders;
use App\Gigs\TransferItem;
use App\Sessions\AppSettings;
use App\Sessions\Sessions;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\PendingReload;
use App\Text\Recovery\RecoverySource;
use App\Text\Saving\Backups;
use App\Text\Saving\PairSource;
use App\Window\CommandMenus;
use App\Window\SettingsWindow;
use App\Window\WindowClipboard;
use App\Window\WindowContentQuestion;
use App\Window\WindowDeleteQuestion;
use App\Window\WindowGuard;
use App\Window\WindowQuestions;
use App\Window\WindowTransferQuestion;
use App\Window\WindowTrash;
use App\Workspace\Clipboard;
use App\Workspace\ContentCompare;
use App\Workspace\ContentQuestion;
use App\Workspace\DeleteQuestion;
use App\Workspace\Deletions;
use App\Workspace\DiskCheck;
use App\Workspace\FileWatch;
use App\Workspace\FolderReader;
use App\Workspace\Leaving;
use App\Workspace\Questions;
use App\Workspace\SavedRows;
use App\Workspace\TextReader;
use App\Workspace\TextSaver;
use App\Workspace\TransferQuestion;
use App\Workspace\Transfers;
use App\Workspace\Trash;
use App\Workspace\UnsavedText;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\QuitRequested;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Core\Bootstrap\ProvisionDatabase;
use Voyager\NutsAndBolts\ServiceProvider;

class CommandServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->registerSingleton(Sessions::class, fn () => new Sessions);
        $this->app->registerSingleton(AppSettings::class, fn () => new AppSettings);

        // The one set of open tabs: the views read it and the commands change it.
        $this->app->registerSingleton(Workspace::class, fn ($app) => new Workspace(
            $app->make(Sessions::class),
            $app->make(AppSettings::class),
        ));

        // What the workspace needs of the window: the clipboard, and answers of the user.
        $this->app->registerSingleton(Clipboard::class, fn ($app) => new WindowClipboard($app->make(Navigator::class)));
        $this->app->registerSingleton(Questions::class, fn ($app) => new WindowQuestions($app->make(Navigator::class), $app->get('event-loop')));

        // Where a file is kept as it was before a save replaced it, for the user who asked for that in the settings.
        $this->app->registerSingleton(Backups::class, fn ($app) => new Backups(
            $app['config']->get('backups.folder'), (int) $app['config']->get('backups.keep'),
        ));

        $this->app->registerSingleton(SavedRows::class, fn ($app) => new SavedRows($app->make(Workspace::class)));
        $this->app->registerSingleton(TextSaver::class, fn ($app) => new TextSaver(
            $app->make(Workspace::class), $app->make(Questions::class), $app->make(SavedRows::class),
            $app->make(AppSettings::class), $app->make(Backups::class),
        ));
        $this->app->registerSingleton(UnsavedText::class, fn ($app) => new UnsavedText(
            $app->make(Workspace::class), $app->make(Questions::class), $app->make(TextSaver::class),
        ));
        $this->app->registerSingleton(Leaving::class, fn ($app) => new Leaving(
            $app->make(Workspace::class), $app->make(Questions::class), $app->make(UnsavedText::class),
        ));
        $this->app->registerSingleton(DiskCheck::class, fn ($app) => new DiskCheck(
            $app->make(Workspace::class), $app->make(Questions::class), $app->get('event-loop'),
        ));
        $this->app->registerSingleton(FileWatch::class, fn ($app) => new FileWatch(
            $app->make(Workspace::class), $app->make(DiskCheck::class), $app->get('event-loop'),
        ));

        // Asks how to compare contents, and has the same workers do it that read the folders.
        $this->app->registerSingleton(ContentQuestion::class, fn ($app) => new WindowContentQuestion($app->make(Navigator::class)));
        $this->app->registerSingleton(ContentCompare::class, fn ($app) => new ContentCompare(
            $app->make(Workspace::class),
            $app->make(AppSettings::class),
            $app->make(ContentQuestion::class),
            $app->get('thread-workers'),
            $app->get('event-loop'),
            fn (mixed ...$pair) => new CompareContents(...$pair),
        ));

        // Says what copying or moving would do, and has those workers do it.
        $this->app->registerSingleton(TransferQuestion::class, fn ($app) => new WindowTransferQuestion($app->make(Navigator::class)));
        $this->app->registerSingleton(Transfers::class, fn ($app) => new Transfers(
            $app->make(Workspace::class),
            $app->make(TransferQuestion::class),
            $app->get('thread-workers'),
            $app->get('event-loop'),
            fn (Task $task) => new TransferItem($task),
            fn (string $base, array $folders) => new RemoveEmptyFolders($base, $folders),
        ));

        // Says what deleting would take away, and does it: in the system's trash, or for good on those workers.
        $this->app->registerSingleton(Trash::class, fn ($app) => new WindowTrash($app->make(Navigator::class)));
        $this->app->registerSingleton(DeleteQuestion::class, fn ($app) => new WindowDeleteQuestion($app->make(Navigator::class)));
        $this->app->registerSingleton(Deletions::class, fn ($app) => new Deletions(
            $app->make(Workspace::class),
            $app->make(AppSettings::class),
            $app->make(DeleteQuestion::class),
            $app->make(Trash::class),
            $app->get('thread-workers'),
            $app->get('event-loop'),
            fn (DeletionTask $task) => new DeleteItem($task),
        ));

        // Every command of the app is added here, so that the bar the window opens with has them all.
        $this->app->registerSingleton(Registry::class, fn ($app) => new Registry($app->make(Workspace::class))->add(
            ...AppCommands::all($app->make(Leaving::class), fn () => $app['signals']->dispatch(new QuitRequested('main'))),
            ...SettingsCommands::all(fn () => $app->make(SettingsWindow::class)->open()),
            ...TabCommands::all($app->make(Leaving::class)),
            ...HomeCommands::all(),
            ...FolderCommands::all($app->make(ContentCompare::class), $app->make(Transfers::class), $app->make(Deletions::class)),
            ...new TextEditCommands($app->make(Clipboard::class), $app->make(Questions::class))->all(),
            ...TextCommands::all(),
            ...new TextFileCommands($app->make(TextSaver::class), $app->make(UnsavedText::class), $app->make(Questions::class))->all(),
            ...new UnavailableCommands($app->make(Questions::class))->all(),
        ));
        $this->app->registerSingleton(Toolbar::class, fn ($app) => new Toolbar($app->make(Registry::class)));

        // Reads the folders of the tabs a view has shown.
        $this->app->registerSingleton(FolderReader::class, fn ($app) => new FolderReader(
            $app->make(Workspace::class),
            $app->get('thread-workers'),
            $app->get('event-loop'),
            fn (string $path, Settings $settings) => new ReadFolder($path, $settings),
        ));

        // Reads and aligns the texts of the tabs a view has shown, on the same workers.
        $this->app->registerSingleton(TextReader::class, fn ($app) => new TextReader(
            $app->make(Workspace::class),
            $app->get('thread-workers'),
            $app->get('event-loop'),
            fn (PairSource $source) => new ReadPair($source),
            fn (PendingAlignment $lines) => new AlignText($lines),
            fn (PendingReload $reload) => new ReloadSide($reload),
            fn (RecoverySource $source) => new RecoverPair($source),
        ));

        $this->app->registerSingleton(CommandMenus::class, fn ($app) => new CommandMenus($app));
        $this->app->registerSingleton(WindowGuard::class, fn ($app) => new WindowGuard($app));
    }

    public function boot(): void
    {
        // A sketch shows one view, and the keys of the app's menus are not to be taken from it. One that
        // shows the commands connects them itself.
        if ($this->app->isRocketRunning()) {
            return;
        }

        // Which commands are enabled depends on the remembered sessions, so the bar is built once the
        // database is there to be asked, which is still before the window opens.
        $this->app['signals']->listen(
            'bootstrapped: '.ProvisionDatabase::class,
            fn () => $this->app->make(CommandMenus::class)->connect(),
        );
    }
}
