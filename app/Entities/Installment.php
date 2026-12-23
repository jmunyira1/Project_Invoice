<?php

namespace App\Entities;

use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;

class Installment extends BaseEntity
{
    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'project_id'      => 'integer',
        'document_id'     => '?integer',
        'amount'          => 'float',
        'due_date'        => '?datetime',
        'sort_order'      => 'integer',
    ];

    // ── Relations ──────────────────────────────────────────────────

    /**
     * Payments recorded for this installment, refunds included.
     *
     * @return list<Payment>
     */
    public function getPayments(): array
    {
        return $this->relation('payments', fn () => model(PaymentModel::class)
            ->where('installment_id', $this->id)->where('voided_at', null)->orderBy('id')->findAll());
    }

    public function getDocument(): ?Document
    {
        return $this->relation('document', fn () => $this->document_id
            ? model(DocumentModel::class)->find($this->document_id)
            : null);
    }

    // ── Computed ───────────────────────────────────────────────────

    /**
     * Once it is invoiced, what counts is what was paid of the invoice.
     */
    public function getPaid(): float
    {
        return $this->getDocument()?->total_paid ?? round(self::sum($this->getPayments(), 'signed_value'), 2);
    }

    public function getBalance(): float
    {
        return $this->getDocument()?->balance ?? round($this->amount - $this->getPaid(), 2);
    }

    public function getIsOverdue(): bool
    {
        return is_past($this->due_date) && $this->getBalance() > 0;
    }

    /**
     * Fraction of this installment settled (0-1).
     */
    public function getProgress(): float
    {
        if ($this->amount <= 0) {
            return 1.0;
        }

        return min(1.0, round($this->getPaid() / $this->amount, 4));
    }

    /**
     * Status derived live from payments + due date (authoritative for display).
     */
    public function getEffectiveStatus(): string
    {
        if ($this->getBalance() <= 0) {
            return 'paid';
        }

        if ($this->getIsOverdue()) {
            return 'overdue';
        }

        return $this->getPaid() > 0 ? 'partial' : 'pending';
    }

    public function getStatusBadge(): string
    {
        return match ($this->getEffectiveStatus()) {
            'paid'    => 'success',
            'partial' => 'info',
            'overdue' => 'danger',
            default   => 'secondary',
        };
    }

    public function getStatusLabel(): string
    {
        return ucfirst($this->getEffectiveStatus());
    }

    /**
     * Store the derived status, from the payments as they are now.
     */
    public function syncStatus(): void
    {
        $this->unsetRelation('payments')->unsetRelation('document');

        model(InstallmentModel::class)->update($this->id, ['status' => $this->getEffectiveStatus()]);
    }
}
