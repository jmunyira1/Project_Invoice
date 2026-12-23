<?php

namespace App\Entities;

use App\Models\DocumentModel;
use App\Models\ExpenseCategoryModel;
use App\Models\ExpensePaymentModel;
use App\Models\ProjectModel;
use App\Models\SupplierModel;

/**
 * Something the business bought or owes: paid at once, later, or in parts.
 */
class Expense extends BaseEntity
{
    protected $casts = [
        'id'                => '?integer',
        'organisation_id'   => 'integer',
        'project_id'        => '?integer',
        'document_id'       => '?integer',
        'supplier_id'       => '?integer',
        'category_id'       => '?integer',
        'repeat_expense_id' => '?integer',
        'amount'            => 'float',
        'tax_amount'        => '?float',
        'foreign_amount'    => '?float',
        'incurred_on'       => '?datetime',
        'due_on'            => '?datetime',
        'voided_at'         => '?datetime',
        'owed'              => '?float',
    ];

    // ── Relations ──────────────────────────────────────────────────

    public function getProject(): ?Project
    {
        return $this->relation('project', fn () => $this->project_id
            ? model(ProjectModel::class)->find($this->project_id)
            : null);
    }

    /**
     * The invoice this was bought for.
     */
    public function getDocument(): ?Document
    {
        return $this->relation('document', fn () => $this->document_id
            ? model(DocumentModel::class)->find($this->document_id)
            : null);
    }

    public function getSupplier(): ?Supplier
    {
        return $this->relation('supplier', fn () => $this->supplier_id
            ? model(SupplierModel::class)->find($this->supplier_id)
            : null);
    }

    public function getCategory(): ?ExpenseCategory
    {
        return $this->relation('category', fn () => $this->category_id
            ? model(ExpenseCategoryModel::class)->find($this->category_id)
            : null);
    }

    /**
     * What was paid for it, cancelled payments included.
     *
     * @return list<ExpensePayment>
     */
    public function getPayments(): array
    {
        return $this->relation('payments', fn () => $this->id
            ? model(ExpensePaymentModel::class)->where('expense_id', $this->id)->orderBy('id')->findAll()
            : []);
    }

    // ── Money ──────────────────────────────────────────────────────

    /**
     * What it costs the business: without the VAT that can be claimed back.
     */
    public function getNetCost(): float
    {
        return round($this->amount - (float) $this->tax_amount, 2);
    }

    /**
     * What has been settled: the money paid and the tax kept back from it.
     */
    public function getPaid(): float
    {
        return round(self::sum($this->getPayments(), static fn (ExpensePayment $p): float => $p->voided_at ? 0.0 : $p->amount + $p->withheld), 2);
    }

    public function getBalance(): float
    {
        return $this->voided_at ? 0.0 : round($this->amount - $this->getPaid(), 2);
    }

    public function getIsOverdue(): bool
    {
        return is_past($this->due_on) && $this->getBalance() > 0;
    }

    // ── Labels ─────────────────────────────────────────────────────

    public function getStatusLabel(): string
    {
        return match (true) {
            $this->voided_at !== null => 'Cancelled',
            $this->getBalance() <= 0  => 'Paid',
            $this->getIsOverdue()     => 'Overdue',
            $this->getPaid() > 0      => 'Part paid',
            default                   => 'To pay',
        };
    }

    public function getStatusBadge(): string
    {
        return match ($this->getStatusLabel()) {
            'Paid'      => 'success',
            'Overdue'   => 'danger',
            'Cancelled' => 'secondary',
            default     => 'warning',
        };
    }
}
