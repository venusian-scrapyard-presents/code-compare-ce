<?php

namespace App\Workspace;

use App\Folders\Row;
use App\Folders\Side;
use App\Text\Reporting\Order;
use App\Workspace\Forms\ReportForm;
use Closure;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Has a report written of the selected pairs of files, to a file the user names.
 */
class FileReports
{
    /**
     * @param  Closure(Order): ShouldPool  $gig  Makes the gig that writes a report, which answers with the reason when it could not.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly FolderQuestion $question,
        private readonly Questions $questions,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $gig,
    ) {}

    /**
     * The full paths of the two files of each selected pair.
     *
     * @return list<array{string, string}>
     */
    public static function pairs(FolderComparison $folders): array
    {
        return array_map(
            fn (Row $row) => [$folders->tree->path($row, Side::LEFT), $folders->tree->path($row, Side::RIGHT)],
            array_values(array_filter($folders->selection?->rows() ?? [], fn (Row $row) => $row->hasContentsToCompare())),
        );
    }

    public function ask(Tab $tab): void
    {
        $pairs = self::pairs($tab->content);

        if ($pairs === [] || $this->question->isAsking() || $this->questions->isAsking()) {
            return;
        }

        $tab->content->notify(null);
        $form = new ReportForm($pairs);

        $this->question->ask(FolderDialog::REPORT, $form, function (bool $agreed) use ($tab, $form): void {
            if ($agreed) {
                // The panel comes when the dialog is out of its way.
                $this->loop->at(0.0, fn () => $this->askPath($tab, $form));
            }
        });
    }

    private function askPath(Tab $tab, ReportForm $form): void
    {
        $name = (count($form->pairs) === 1 ? pathinfo($form->pairs[0][0], PATHINFO_FILENAME).' ' : '')."report.{$form->format->extension()}";

        $this->questions->askPath($name, null, function (?string $path) use ($tab, $form): void {
            if (! is_null($path)) {
                $this->write($tab, new Order($form->pairs, $path, $form->format, $form->extent));
            }
        });
    }

    private function write(Tab $tab, Order $order): void
    {
        $name = basename($order->path);
        $tell = fn (?string $problem) => $this->loop->at(0.0, fn () => $this->tell($tab, $problem ?? "The report is in “{$name}”."));
        $failed = fn (Throwable $e) => $tell("The report could not be written. {$e->getMessage()}");

        $this->tell($tab, "Writing “{$name}”…");

        try {
            $this->pool->submit(($this->gig)($order))->then($tell, $failed);
        } catch (Throwable $e) {
            $failed($e);
        }
    }

    private function tell(Tab $tab, string $notice): void
    {
        if ($tab->content instanceof FolderComparison) {
            $tab->content->notify($notice);
            $this->workspace->touch($tab);
        }
    }
}
