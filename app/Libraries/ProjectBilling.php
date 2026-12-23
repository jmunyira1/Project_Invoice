<?php

namespace App\Libraries;

use App\Entities\Installment;
use App\Entities\Project;

/**
 * What to put on a project's next invoice: all of it, a part, or the rest.
 *
 * Every method returns document lines (see DocumentWriter), before VAT.
 */
class ProjectBilling
{
    public function __construct(private readonly Project $project)
    {
    }

    /**
     * The whole project: its deliverables and, when another price was agreed,
     * the difference.
     *
     * @return list<array<string, mixed>>
     */
    public function whole(): array
    {
        $project = $this->project;
        $lines   = [];
        $listed  = [];

        foreach ($project->deliverables as $deliverable) {
            $rate          = $project->organisation->effectiveTaxRate($deliverable->tax_rate);
            $listed[(string) $rate] = ($listed[(string) $rate] ?? 0.0) + $deliverable->total_price;
            $lines[]       = self::line($deliverable->name, $deliverable->unit_price, $rate, $deliverable->quantity, $deliverable->description);
        }

        // Only a price was agreed; the deliverables just say what is included.
        if (array_sum($listed) <= 0 && $project->total_value > 0) {
            $included = implode(', ', array_column($lines, 'name'));

            return [self::line($project->title, $project->total_value, $project->organisation->effectiveTaxRate(), 1, $included ?: null)];
        }

        foreach ($project->net_by_rate as $rate => $net) {
            $difference = round($net - ($listed[$rate] ?? 0.0), 2);

            if ($difference != 0) {
                $lines[] = self::line($difference < 0 ? 'Agreed discount' : 'Adjustment to the agreed price', $difference, (float) $rate);
            }
        }

        return $lines;
    }

    /**
     * What was not invoiced before: the whole project, less the invoices so
     * far. Nothing when all of it was invoiced.
     *
     * @return list<array<string, mixed>>
     */
    public function rest(): array
    {
        if ($this->project->left_to_invoice <= 0) {
            return [];
        }

        $lines    = $this->whole();
        $numbers  = [];
        $invoiced = [];

        foreach ($this->project->invoices as $invoice) {
            $numbers[] = $invoice->number;

            foreach ($invoice->lines as $line) {
                if (! $line->is_discount) { // a discount leaves nothing to invoice later
                    $invoiced[(string) $line->tax_rate] = ($invoiced[(string) $line->tax_rate] ?? 0.0) + $line->total_price;
                }
            }
        }

        foreach ($invoiced as $rate => $net) {
            if (round($net, 2) != 0) {
                $lines[] = self::line('Less already invoiced (' . implode(', ', $numbers) . ')', -round($net, 2), (float) $rate);
            }
        }

        return $lines;
    }

    /**
     * Part of the price, for example a deposit. $amount is before VAT.
     *
     * @return list<array<string, mixed>>
     */
    public function part(float $amount, string $name): array
    {
        $rates = Money::split($amount, $this->project->net_by_rate)
            ?: [(string) $this->project->organisation->effectiveTaxRate() => $amount];
        $lines = [];

        foreach ($rates as $rate => $net) {
            if ($net > 0) {
                $lines[] = self::line($name, $net, (float) $rate, 1, $this->project->title);
            }
        }

        return $lines;
    }

    /**
     * An installment of the plan. Its amount is what the client pays, so it
     * includes VAT.
     *
     * @return list<array<string, mixed>>
     */
    public function installment(Installment $installment): array
    {
        $gross = $this->project->gross_value;
        $net   = $gross > 0
            ? $installment->amount * $this->project->total_value / $gross
            : $installment->amount / (1 + $this->project->organisation->effectiveTaxRate() / 100);

        return $this->part(round($net, 2), $installment->label);
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(string $name, float $price, float $taxRate, float $quantity = 1, ?string $description = null): array
    {
        return [
            'name'        => $name,
            'description' => $description,
            'quantity'    => $quantity,
            'unit_price'  => $price,
            'tax_rate'    => $taxRate,
        ];
    }
}
