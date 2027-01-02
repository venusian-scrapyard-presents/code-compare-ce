<?php

namespace App\Text\Reporting;

use App\Text\Comparison;
use App\Text\Difference;
use App\Text\Document;
use App\Text\Inline;
use App\Text\LineResult;
use App\Text\ReadFailed;
use App\Text\Row;
use App\Text\Saving\FileWriter;
use App\Text\Saving\SaveFailed;
use App\Text\Side;

/**
 * Writes what differs between pairs of files into one file, to be read without the app. Files are read and
 * compared one pair after the other, and a pair that cannot be read is told of in its place.
 */
readonly class Report
{
    public function __construct(private Order $order) {}

    /**
     * Write it, and give the reason when that did not work.
     */
    public function write(): ?string
    {
        try {
            FileWriter::write($this->order->path, $this->text());

            return null;
        } catch (SaveFailed $failure) {
            return $failure->getMessage();
        }
    }

    public function text(): string
    {
        $parts = array_map(fn (array $pair) => $this->pair(...$pair), $this->order->pairs);

        return $this->order->format === Format::TEXT
            ? implode("\n\n", $parts)."\n"
            : $this->page(implode("\n", $parts));
    }

    private function pair(string $left, string $right): string
    {
        try {
            $comparison = Comparison::of(Document::read($left), Document::read($right), $this->order->settings);
        } catch (ReadFailed $failure) {
            return $this->headed($left, $right, $failure->getMessage(), '');
        }

        $sections = $comparison->sections($this->order->settings->ignoreUnimportant);
        $body = '';
        $before = -1;

        foreach ($this->shown($comparison) as [$from, $to]) {
            $body .= $from > $before + 1 ? $this->gap($from - $before - 1) : '';

            for ($place = $from; $place <= $to; $place++) {
                $body .= $this->row($comparison, $comparison->row($place));
            }

            $before = $to;
        }

        $left_out = count($comparison) - $before - 1;
        $body .= $left_out > 0 ? $this->gap($left_out) : '';

        return $this->headed($left, $right, match ($sections) {
            0 => 'The texts are the same.',
            1 => '1 difference.',
            default => number_format($sections).' differences.',
        }, $body);
    }

    private function differs(Row $row): bool
    {
        return Comparison::isDifference($row->result, $this->order->settings->ignoreUnimportant);
    }

    /**
     * The stretches of rows to show, each as its first and its last row.
     *
     * @return list<array{int, int}>
     */
    private function shown(Comparison $comparison): array
    {
        $around = $this->order->extent->around();
        $last = count($comparison) - 1;

        if (is_null($around)) {
            return [[0, $last]];
        }

        $shown = [];

        foreach ($comparison->runs()->runs() as [$from, $count, , , $result]) {
            if (! Comparison::isDifference($result, $this->order->settings->ignoreUnimportant)) {
                continue;
            }

            [$from, $to] = [max(0, $from - $around), min($last, $from + $count - 1 + $around)];
            $before = array_key_last($shown);

            if (! is_null($before) && $from <= $shown[$before][1] + 1) {
                $shown[$before][1] = max($to, $shown[$before][1]);
            } else {
                $shown[] = [$from, $to];
            }
        }

        return $shown;
    }

    private function headed(string $left, string $right, string $result, string $body): string
    {
        if ($this->order->format === Format::TEXT) {
            return "Left:  {$left}\nRight: {$right}\n{$result}\n".($body === '' ? '' : "\n".rtrim($body, "\n"));
        }

        [$left, $right, $result] = array_map($this->escape(...), [$left, $right, $result]);

        return "<section>\n<h2>{$left}<br>{$right}</h2>\n<p>{$result}</p>\n".($body === '' ? '' : "<table>\n{$body}</table>\n").'</section>';
    }

    private function gap(int $count): string
    {
        $lines = number_format($count).($count === 1 ? ' line' : ' lines').' alike';

        return $this->order->format === Format::TEXT ? "      … {$lines}\n" : "<tr class=\"gap\"><td colspan=\"4\">{$lines}</td></tr>\n";
    }

    private function row(Comparison $comparison, Row $row): string
    {
        return $this->order->format === Format::TEXT ? $this->lines($comparison, $row) : $this->cells($comparison, $row);
    }

    private function lines(Comparison $comparison, Row $row): string
    {
        $line = fn (Side $side, string $sign): string => is_null($number = $row->line($side))
            ? ''
            : sprintf("%s %6d  %s\n", $sign, $number + 1, $comparison->document($side)->line($number)->text);

        return $this->differs($row) ? $line(Side::LEFT, '<').$line(Side::RIGHT, '>') : $line(Side::LEFT, ' ');
    }

    private function cells(Comparison $comparison, Row $row): string
    {
        $isDifferent = $this->differs($row);
        $lines = array_map(
            fn (Side $side) => is_null($number = $row->line($side)) ? null : $comparison->document($side)->line($number),
            Side::cases(),
        );
        $segments = $isDifferent ? new Inline($this->order->settings)->segments(...$lines) : [];
        $cells = '';

        foreach (Side::cases() as $place => $side) {
            if (is_null($lines[$place])) {
                $cells .= '<td class="number"></td><td class="none"></td>';

                continue;
            }

            $text = $lines[$place]->text;
            $marked = '';
            $at = 0;

            foreach ($segments as $segment) {
                [$from, $to] = $side === Side::LEFT ? [$segment->leftStart, $segment->leftEnd] : [$segment->rightStart, $segment->rightEnd];

                if ($segment->isLineEnding || $segment->difference === Difference::SAME || $to <= $from) {
                    continue;
                }

                $class = $segment->difference === Difference::IMPORTANT ? 'important' : 'unimportant';
                $marked .= $this->escape(substr($text, $at, $from - $at))."<mark class=\"{$class}\">".$this->escape(substr($text, $from, $to - $from)).'</mark>';
                $at = $to;
            }

            $number = $row->line($side) + 1;
            $cells .= "<td class=\"number\">{$number}</td><td>{$marked}".$this->escape(substr($text, $at)).'</td>';
        }

        return ($isDifferent ? '<tr class="'.($row->result === LineResult::IMPORTANT ? 'differs' : 'minor').'">' : '<tr>')."{$cells}</tr>\n";
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function page(string $body): string
    {
        return <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
            <meta charset="utf-8">
            <title>File report</title>
            <style>
            :root { color-scheme: light dark; }
            body { font: 13px/1.5 system-ui, sans-serif; margin: 24px; }
            h2 { font-size: 13px; margin: 24px 0 4px; overflow-wrap: anywhere; }
            p { margin: 0 0 8px; }
            table { border-collapse: collapse; table-layout: fixed; width: 100%; font: 12px/1.45 ui-monospace, monospace; }
            td { padding: 0 6px; vertical-align: top; white-space: pre-wrap; overflow-wrap: anywhere; }
            td.number { width: 52px; text-align: right; opacity: .55; user-select: none; }
            td.none { background: rgba(128, 128, 128, .15); }
            tr.differs td { background: rgba(255, 70, 70, .13); }
            tr.minor td { background: rgba(70, 110, 255, .13); }
            tr.gap td { text-align: center; opacity: .6; padding: 4px; border-block: 1px solid rgba(128, 128, 128, .3); }
            mark { background: none; color: inherit; font-weight: 700; }
            mark.important { color: #d11; }
            mark.unimportant { color: #36c; }
            </style>
            </head>
            <body>
            {$body}
            </body>
            </html>

            HTML;
    }
}
