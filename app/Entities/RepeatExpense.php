<?php

namespace App\Entities;

use App\Libraries\RepeatPeriod;
use App\Models\ExpenseCategoryModel;
use App\Models\SupplierModel;

/**
 * An expense that comes back: rent, internet, a software subscription.
 */
class RepeatExpense extends BaseEntity
{
    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'supplier_id'     => '?integer',
        'category_id'     => '?integer',
        'amount'          => 'float',
        'foreign_amount'  => '?float',
        'next_on'         => '?datetime',
        'anchor_day'      => 'integer',
        'stopped_at'      => '?datetime',
    ];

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

    public function getPeriodLabel(): string
    {
        return RepeatPeriod::LABELS[$this->period] ?? (string) $this->period;
    }

    /**
     * What it costs per month, whatever the period.
     */
    public function getMonthlyAmount(): float
    {
        return round($this->amount / RepeatPeriod::MONTHS[$this->period], 2);
    }
}
