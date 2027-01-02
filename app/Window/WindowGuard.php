<?php

namespace App\Window;

use App\Workspace\DiskCheck;
use App\Workspace\FilesInHand;
use App\Workspace\FileWatch;
use App\Workspace\FolderComparison;
use App\Workspace\Leaving;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocused;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\Core\FrameworkCore;

/**
 * Keeps the app's window from closing while something would be lost with it, until the user has said what
 * is to become of that, and has the files of the active tab looked at when the window comes to the front.
 */
class WindowGuard
{
    public function __construct(private readonly FrameworkCore $app) {}

    public function connect(): void
    {
        $workspace = $this->app->make(Workspace::class);
        $navigator = $this->app->make(Navigator::class);
        $check = $this->app->make(DiskCheck::class);
        $leaving = $this->app->make(Leaving::class);

        // The files of a text comparison are watched while the window stays where it is, where the loop can.
        $this->app->make(FileWatch::class)->connect();

        // A window that may close at once does so by itself, without anything being asked here.
        $workspace->onChange(function () use ($workspace, $navigator, $leaving): void {
            if ($navigator->attached('main')) {
                $navigator->kit('main')->confirmClose($leaving->holdsTheApp());
            }
        });

        $this->app['signals']->listen(WindowCloseRequested::class, function (WindowCloseRequested $request) use ($navigator, $leaving): void {
            if ($request->window === 'main' && $navigator->attached('main')) {
                $leaving->quit(fn () => $navigator->kit('main')->window()->close());
            }
        });

        // Told to stop by the system or from a terminal, the app finishes the files in hand. Nobody is asked then.
        $loop = $this->app->get('event-loop');
        $files = $this->app->make(FilesInHand::class);
        $loop->onStopSignal(function (int $signal) use ($loop, $files): bool {
            if (! $files->areThere()) {
                return false;
            }

            // On a Mac the signal is still held back by the workers, and would end the app as they let it in.
            pcntl_signal($signal, SIG_IGN);
            pcntl_signal($signal, SIG_DFL);
            $files->finish(fn () => $loop->stop(128 + $signal));

            return true;
        });

        $this->app['signals']->listen(WindowFocused::class, function (WindowFocused $focused) use ($workspace, $check): void {
            if ($focused->window !== 'main') {
                return;
            }

            // Another program may have changed what is shown: a text is asked about, folders are read again.
            $check->check($workspace->active);

            if ($workspace->active->content instanceof FolderComparison && $workspace->active->content->lookAgain()) {
                $workspace->touch($workspace->active);
            }
        });
    }
}
