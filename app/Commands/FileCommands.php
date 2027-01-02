<?php

namespace App\Commands;

use App\Folders\Row;
use App\Folders\Sync\Direction;
use App\Folders\Transfers\Action;
use App\Workspace\Alterations;
use App\Workspace\Clipboard;
use App\Workspace\FileReports;
use App\Workspace\FolderBrowser;
use App\Workspace\FolderComparison;
use App\Workspace\FolderDialog;
use App\Workspace\FolderQuestion;
use App\Workspace\FolderTransfers;
use App\Workspace\Forms\ExcludeForm;
use App\Workspace\OutsideApps;
use App\Workspace\Synchronizations;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands on the files and folders that are selected in a folder comparison, besides copying, moving and
 * deleting between its sides. Each that changes something on disk asks first.
 */
class FileCommands
{
    public function __construct(
        private readonly Alterations $alterations,
        private readonly FolderTransfers $transfers,
        private readonly Synchronizations $synchronizations,
        private readonly FileReports $reports,
        private readonly OutsideApps $apps,
        private readonly FolderQuestion $question,
        private readonly Clipboard $clipboard,
    ) {}

    /**
     * @return list<Command>
     */
    public function all(): array
    {
        $isPicked = fn (FolderComparison $folders) => $folders->picked() !== [];
        $canChange = fn (FolderComparison $folders) => $isPicked($folders) && ! $folders->isRunning();
        $onOneSide = fn (FolderComparison $folders) => ! is_null($folders->pickedSide()) && ! $folders->isRunning();

        return [
            $this->command('open-default', 'Default Application', null, fn (Workspace $workspace) => $this->apps->open($workspace->active), $isPicked),
            $this->command('open-application', 'Other Application…', null, fn (Workspace $workspace) => $this->apps->openWith($workspace->active), $isPicked),
            $this->command('reveal', PHP_OS_FAMILY === 'Darwin' ? 'Show in Finder' : 'Show in Files', null, fn (Workspace $workspace) => $this->apps->show($workspace->active), $isPicked),
            $this->command('compare-to', 'Compare To…', Group::ACTIONS, $this->compareTo(...), fn (FolderComparison $folders) => count($folders->picked()) === 1, beginsSection: true),
            $this->command('copy-to-folder', 'Copy to Folder…', Group::ACTIONS, fn (Workspace $workspace) => $this->transfers->ask($workspace->active, Action::COPY), $onOneSide),
            $this->command('move-to-folder', 'Move to Folder…', Group::ACTIONS, fn (Workspace $workspace) => $this->transfers->ask($workspace->active, Action::MOVE), $onOneSide),
            $this->command('rename', 'Rename…', Group::ACTIONS, fn (Workspace $workspace) => $this->alterations->rename($workspace->active), $canChange),
            $this->command('attributes', 'Attributes…', Group::ACTIONS, fn (Workspace $workspace) => $this->alterations->changeAttributes($workspace->active), $canChange),
            $this->command('touch', 'Touch…', Group::ACTIONS, fn (Workspace $workspace) => $this->alterations->touch($workspace->active), $canChange),
            $this->command('exclude', 'Exclude…', Group::ACTIONS, $this->exclude(...), fn (FolderComparison $folders) => ! $folders->selection->isEmpty()),
            $this->command('new-folder', 'New Folder…', Group::ACTIONS, fn (Workspace $workspace) => $this->alterations->makeFolder($workspace->active), fn (FolderComparison $folders) => $folders->session->hasSide() && ! $folders->isRunning()),
            $this->command('copy-filename', 'Copy Filename', Group::ACTIONS, $this->copyFilename(...), $isPicked),
            new Command(
                id: 'folders.ignored',
                title: 'Ignored',
                group: Group::ACTIONS,
                run: self::ignore(...),
                tab: TabKind::FOLDERS,
                enabled: fn (Workspace $workspace) => $workspace->folders()->selection?->isEmpty() === false,
                checked: fn (Workspace $workspace) => self::isIgnored($workspace->folders()),
            ),
            $this->command('file-compare-report', 'File Compare Report…', Group::ACTIONS, fn (Workspace $workspace) => $this->reports->ask($workspace->active), fn (FolderComparison $folders) => array_any($folders->selection->rows(), fn (Row $row) => $row->hasContentsToCompare())),
            ...array_map(fn (Direction $direction) => $this->command(
                self::syncId($direction),
                $direction->title().'…',
                null,
                fn (Workspace $workspace) => $this->synchronizations->ask($workspace->active, $direction),
                fn (FolderComparison $folders) => ! $folders->selection->isEmpty() && $folders->session->isComplete() && ! $folders->isRunning(),
            ), Direction::cases()),
        ];
    }

    /**
     * The ways to open what is selected in another application.
     */
    public static function openWith(): Submenu
    {
        return new Submenu('Open With', ['folders.open-default', 'folders.open-application', 'folders.reveal']);
    }

    public static function synchronize(): Submenu
    {
        return new Submenu('Synchronize', array_map(fn (Direction $direction) => 'folders.'.self::syncId($direction), Direction::cases()));
    }

    private static function syncId(Direction $direction): string
    {
        return strtolower(str_replace('_', '-', $direction->name));
    }

    /**
     * @param  (Closure(FolderComparison): bool)  $enabled
     */
    private function command(string $id, string $title, ?Group $group, Closure $run, Closure $enabled, bool $beginsSection = false): Command
    {
        return new Command(
            id: "folders.{$id}",
            title: $title,
            group: $group,
            run: $run,
            tab: TabKind::FOLDERS,
            enabled: fn (Workspace $workspace) => ! is_null($workspace->folders()->tree) && $enabled($workspace->folders()),
            beginsSection: $beginsSection,
        );
    }

    /**
     * Wait for a second item to be clicked, which the selected one is then compared with.
     */
    private function compareTo(Workspace $workspace): void
    {
        $folders = $workspace->folders();
        [$row, $side] = $folders->picked()[0];
        $folders->comparesNext = [$row, $side];
        $folders->notify('Click the '.($row->isFolder() ? 'folder' : 'file')." to compare “{$row->name($side)}” with. Escape leaves it.");
        $workspace->touch($workspace->active);
    }

    private function exclude(Workspace $workspace): void
    {
        $tab = $workspace->active;
        $folders = $tab->content;

        if ($this->question->isAsking()) {
            return;
        }

        $form = new ExcludeForm($folders->selection->rows());

        $this->question->ask(FolderDialog::EXCLUDE, $form, function (bool $agreed) use ($workspace, $tab, $folders, $form): void {
            if ($agreed && $tab->content === $folders) {
                new FolderBrowser($workspace, $tab)->filter(names: $form->added($folders->session->settings->filters->names));
            }
        });
    }

    private function copyFilename(Workspace $workspace): void
    {
        $folders = $workspace->folders();
        $folders->notify($this->clipboard->write(implode("\n", OutsideApps::paths($folders))) ? null : 'The clipboard did not take the text.');
        $workspace->touch($workspace->active);
    }

    private static function ignore(Workspace $workspace): void
    {
        $folders = $workspace->folders();
        $folders->notify(null);
        $folders->tree->ignore($folders->selection->rows(), ! self::isIgnored($folders));
        $folders->rowsHidden();
        $workspace->touch($workspace->active);
    }

    private static function isIgnored(FolderComparison $folders): bool
    {
        $rows = $folders->selection?->rows() ?? [];

        return $rows !== [] && array_all($rows, fn (Row $row) => $row->isMarkedIgnored);
    }
}
