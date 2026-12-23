<?php

namespace App\Entities;

use App\Libraries\Money;
use App\Models\ClientModel;
use App\Models\DeliverableModel;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;
use App\Models\InstallmentModel;
use App\Models\OrganisationModel;
use App\Models\PaymentModel;
use App\Models\ProjectFileModel;

class Project extends BaseEntity
{
    public const STATUSES = ['draft', 'quoted', 'active', 'completed', 'cancelled'];

    protected $casts = [
        'id'                 => '?integer',
        'organisation_id'    => 'integer',
        'client_id'          => 'integer',
        'value'              => '?float',
        'due_date'           => '?datetime',
        'deliverables_count' => '?integer',
    ];

    // ── Relations ──────────────────────────────────────────────────

    public function getOrganisation(): ?Organisation
    {
        return $this->relation('organisation', fn () => model(OrganisationModel::class)->find($this->organisation_id));
    }

    public function getClient(): ?Client
    {
        return $this->relation('client', fn () => model(ClientModel::class)->find($this->client_id));
    }

    /**
     * @return list<Deliverable>
     */
    public function getDeliverables(): array
    {
        return $this->relation('deliverables', fn () => model(DeliverableModel::class)
            ->where('project_id', $this->id)->orderBy('id')->findAll());
    }

    /**
     * What was spent on this project.
     *
     * @return list<Expense>
     */
    public function getExpenses(): array
    {
        return $this->relation('expenses', fn () => model(ExpenseModel::class)
            ->where('project_id', $this->id)->where('voided_at', null)
            ->orderBy('incurred_on', 'DESC')->orderBy('id', 'DESC')->findAll());
    }

    /**
     * @return list<Document>
     */
    public function getDocuments(): array
    {
        return $this->relation('documents', fn () => model(DocumentModel::class)
            ->where('project_id', $this->id)->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->findAll());
    }

    /**
     * The project's invoices that count, drafts included.
     *
     * @return list<Document>
     */
    public function getInvoices(): array
    {
        return array_values(array_filter($this->getDocuments(), static fn (Document $d): bool => $d->type === 'invoice' && $d->voided_at === null));
    }

    /**
     * Money received for this project and given back, the latest first.
     *
     * @return list<Payment>
     */
    public function getPayments(): array
    {
        return $this->relation('payments', fn () => model(PaymentModel::class)
            ->where('project_id', $this->id)->where('voided_at', null)
            ->orderBy('paid_on', 'DESC')->orderBy('id', 'DESC')->findAll());
    }

    /**
     * @return list<Installment>
     */
    public function getInstallments(): array
    {
        return $this->relation('installments', fn () => model(InstallmentModel::class)
            ->where('project_id', $this->id)->orderBy('sort_order')->orderBy('id')->findAll());
    }

    /**
     * @return list<ProjectFile>
     */
    public function getFiles(): array
    {
        return $this->relation('files', fn () => model(ProjectFileModel::class)
            ->where('project_id', $this->id)->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->findAll());
    }

    // ── Computed values ────────────────────────────────────────────

    /**
     * Sum of all deliverable line items.
     */
    public function getDeliverablesTotal(): float
    {
        return self::sum($this->getDeliverables(), 'total_price');
    }

    /**
     * Headline value of the project (what we charge the client, before VAT):
     * the value agreed up front when there is one, otherwise the deliverables.
     */
    public function getTotalValue(): float
    {
        return $this->value ?? $this->getDeliverablesTotal();
    }

    /**
     * Total internal costs.
     */
    public function getTotalCosts(): float
    {
        return self::sum($this->getExpenses(), 'net_cost');
    }

    /**
     * Gross profit = what the client is charged (before VAT) - costs.
     */
    public function getProfit(): float
    {
        return round($this->getCharged() - $this->getTotalCosts(), 2);
    }

    /**
     * What the client has paid for this project, less what was given back.
     */
    public function getTotalPaid(): float
    {
        return round(self::sum($this->getPayments(), 'signed_value'), 2);
    }

    /**
     * What was paid when this payment was recorded, that one included.
     */
    public function paidUntil(int $paymentId): float
    {
        return round(self::sum(array_filter(
            $this->getPayments(),
            static fn (Payment $p): bool => $p->id <= $paymentId,
        ), 'signed_value'), 2);
    }

    /**
     * The value before VAT, split by VAT rate. When an agreed value replaces
     * the deliverables' total, it is split the way the deliverables are.
     *
     * @return array<string, float> rate => amount
     */
    public function getNetByRate(): array
    {
        $org = $this->getOrganisation();
        $net = [];

        foreach ($this->getDeliverables() as $deliverable) {
            $rate       = (string) $org->effectiveTaxRate($deliverable->tax_rate);
            $net[$rate] = ($net[$rate] ?? 0.0) + $deliverable->total_price;
        }

        if ($this->value === null) {
            return array_map(static fn (float $part): float => round($part, 2), $net);
        }

        return Money::split($this->value, $net) ?: [(string) $org->effectiveTaxRate() => $this->value];
    }

    /**
     * VAT the client is charged across the project (0 when the organisation is
     * not VAT registered). Mirrors how invoices compute tax, so on-screen
     * figures reconcile with the documents the client receives.
     */
    public function getTaxTotal(): float
    {
        $tax = 0.0;

        foreach ($this->getNetByRate() as $rate => $net) {
            $tax += $net * (float) $rate / 100;
        }

        return round($tax, 2);
    }

    /**
     * The project's value including VAT.
     */
    public function getGrossValue(): float
    {
        return round($this->getTotalValue() + $this->getTaxTotal(), 2);
    }

    /**
     * What has been invoiced so far, including VAT.
     */
    public function getInvoicedTotal(): float
    {
        return round(self::sum($this->getInvoices(), 'total'), 2);
    }

    /**
     * What the client is charged in all, before VAT: the project's value less
     * the discounts on its invoices, or what was invoiced if that is more
     * (extra work).
     */
    public function getCharged(): float
    {
        return max(
            round($this->getTotalValue() - $this->discounts('total_price'), 2),
            round(self::sum($this->getInvoices(), 'subtotal'), 2),
        );
    }

    /**
     * The same including VAT: what the client pays in all.
     */
    public function getClientTotal(): float
    {
        return max(round($this->getGrossValue() - $this->discounts('total_with_tax'), 2), $this->getInvoicedTotal());
    }

    /**
     * What is not on an invoice yet, before VAT.
     */
    public function getLeftToInvoice(): float
    {
        return round($this->getCharged() - self::sum($this->getInvoices(), 'subtotal'), 2);
    }

    /**
     * The discounts given on the project's invoices.
     */
    private function discounts(string $field): float
    {
        return -self::sum($this->getInvoices(), static fn (Document $d): float => self::sum(
            array_filter($d->lines, static fn (DocumentLine $l): bool => $l->is_discount),
            $field,
        ));
    }

    /**
     * What the client still has to pay, invoiced or not.
     */
    public function getBalance(): float
    {
        return round($this->getClientTotal() - $this->getTotalPaid(), 2);
    }

    /**
     * Percentage of the total collected so far (0-100).
     */
    public function getPaidPercent(): float
    {
        $total = $this->getClientTotal();

        return $total <= 0 ? 0.0 : max(0.0, min(100.0, round($this->getTotalPaid() / $total * 100, 1)));
    }

    /**
     * Total value scheduled across the installment plan.
     */
    public function getScheduledTotal(): float
    {
        return self::sum($this->getInstallments(), 'amount');
    }

    public function getStatusBadge(): string
    {
        return self::badgeFor((string) $this->status);
    }

    public static function badgeFor(string $status): string
    {
        return match ($status) {
            'quoted'    => 'info',
            'active'    => 'primary',
            'completed' => 'success',
            'cancelled' => 'danger',
            default     => 'secondary',
        };
    }

    /**
     * The statuses this project may move to from its current one.
     *
     * @return list<string>
     */
    public function getAllowedTransitions(): array
    {
        return match ($this->status) {
            'draft'     => ['quoted', 'active', 'cancelled'],
            'quoted'    => ['active', 'cancelled'],
            'active'    => ['completed', 'cancelled'],
            'cancelled' => ['draft'],
            default     => [],
        };
    }
}
