<?php

namespace App\Entities;

use App\Models\ClientModel;
use App\Models\CostModel;
use App\Models\DeliverableModel;
use App\Models\DocumentModel;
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
     * @return list<Cost>
     */
    public function getCosts(): array
    {
        return $this->relation('costs', fn () => model(CostModel::class)
            ->where('project_id', $this->id)->orderBy('incurred_on', 'DESC')->orderBy('id', 'DESC')->findAll());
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
     * @return list<Payment>
     */
    public function getPayments(): array
    {
        return $this->relation('payments', fn () => model(PaymentModel::class)
            ->where('project_id', $this->id)->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->findAll());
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
        return self::sum($this->getCosts(), 'amount');
    }

    /**
     * Gross profit = value - costs.
     */
    public function getProfit(): float
    {
        return $this->getTotalValue() - $this->getTotalCosts();
    }

    /**
     * Total amount paid against this project.
     */
    public function getTotalPaid(): float
    {
        return self::sum($this->getPayments(), 'amount');
    }

    /**
     * VAT the client is charged across the project (0 when the organisation is
     * not VAT registered). Mirrors how invoices compute tax, so on-screen
     * figures reconcile with the documents the client receives.
     */
    public function getTaxTotal(): float
    {
        $org = $this->getOrganisation();

        if ($org === null || ! $org->vat_registered) {
            return 0.0;
        }

        if ($this->value !== null) {
            return round($this->value * ($org->default_tax_rate / 100), 2);
        }

        return round(self::sum(
            $this->getDeliverables(),
            static fn (Deliverable $d): float => $d->total_price * ($org->effectiveTaxRate($d->tax_rate) / 100),
        ), 2);
    }

    /**
     * Total the client owes, including VAT.
     */
    public function getGrossValue(): float
    {
        return round($this->getTotalValue() + $this->getTaxTotal(), 2);
    }

    /**
     * Outstanding balance = gross value (incl. VAT) - paid.
     */
    public function getBalance(): float
    {
        return round($this->getGrossValue() - $this->getTotalPaid(), 2);
    }

    /**
     * Total received as deposits.
     */
    public function getDepositPaid(): float
    {
        return self::sum(
            array_filter($this->getPayments(), static fn (Payment $p): bool => $p->kind === 'deposit'),
            'amount',
        );
    }

    /**
     * Percentage of the project value collected so far (0-100).
     */
    public function getPaidPercent(): float
    {
        $gross = $this->getGrossValue();

        if ($gross <= 0) {
            return 0.0;
        }

        return min(100.0, round(($this->getTotalPaid() / $gross) * 100, 1));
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
