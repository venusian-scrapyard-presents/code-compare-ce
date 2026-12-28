<?php

namespace Tests\Fixtures;

/**
 * A source file as lines, to make realistic pairs of files from: the tests take a copy and edit it
 * the way a programmer would.
 */
class SourceFiles
{
    /**
     * A class of five methods.
     *
     * @return list<string>
     */
    public static function calculator(): array
    {
        return explode("\n", <<<'SOURCE'
            <?php

            namespace App\Billing;

            use App\Models\Customer;
            use App\Models\Invoice;
            use DateTimeInterface;

            class InvoiceCalculator
            {
                private float $taxRate;

                public function __construct(float $taxRate = 0.2)
                {
                    $this->taxRate = $taxRate;
                }

                public function subtotal(Invoice $invoice): float
                {
                    $subtotal = 0.0;

                    foreach ($invoice->lines as $line) {
                        $subtotal += $line->quantity * $line->price;
                    }

                    return $subtotal;
                }

                public function tax(Invoice $invoice): float
                {
                    return round($this->subtotal($invoice) * $this->taxRate, 2);
                }

                public function total(Invoice $invoice): float
                {
                    return $this->subtotal($invoice) + $this->tax($invoice);
                }

                public function isOverdue(Invoice $invoice, DateTimeInterface $today): bool
                {
                    if ($invoice->paid) {
                        return false;
                    }

                    return $invoice->dueDate < $today;
                }

                public function discountFor(Customer $customer): float
                {
                    if ($customer->orders > 50) {
                        return 0.1;
                    }

                    if ($customer->orders > 10) {
                        return 0.05;
                    }

                    return 0.0;
                }
            }
            SOURCE);
    }

    /**
     * A long class: so many methods that differ in their names and numbers and share everything else.
     *
     * @return list<string>
     */
    public static function long(int $methods): array
    {
        $lines = ['<?php', '', 'class Steps', '{'];

        for ($step = 1; $step <= $methods; $step++) {
            array_push(
                $lines,
                "    public function step{$step}(array \$items): int",
                '    {',
                '        $total = 0;',
                '',
                '        foreach ($items as $item) {',
                "            if (\$item->kind === {$step}) {",
                '                $total += $item->amount;',
                '            }',
                '        }',
                '',
                '        return $total;',
                '    }',
                '',
            );
        }

        return [...$lines, '}', ''];
    }

    /**
     * Where a line stands in a file.
     *
     * @param  list<string>  $lines
     */
    public static function find(array $lines, string $line): int
    {
        return array_search($line, $lines, true);
    }
}
