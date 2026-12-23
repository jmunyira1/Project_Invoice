<?php

namespace App\Entities;

use App\Models\AccountModel;
use App\Models\ExpenseModel;

/**
 * Money paid for an expense. Without an account, it was paid with the owner's
 * own money.
 */
class ExpensePayment extends BaseEntity
{
    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'expense_id'      => 'integer',
        'account_id'      => '?integer',
        'amount'          => 'float',
        'withheld'        => 'float',
        'fee'             => 'float',
        'paid_on'         => '?datetime',
        'voided_at'       => '?datetime',
    ];

    public function getExpense(): ?Expense
    {
        return $this->relation('expense', fn () => model(ExpenseModel::class)->find($this->expense_id));
    }

    public function getAccount(): ?Account
    {
        return $this->relation('account', fn () => $this->account_id
            ? model(AccountModel::class)->find($this->account_id)
            : null);
    }
}
