<?php

namespace App\Entities;

use App\Libraries\Ledger;

/**
 * Where the business keeps money: M-Pesa, a bank account, cash.
 */
class Account extends BaseEntity
{
    public const TYPES = [
        'mpesa' => 'M-Pesa',
        'bank'  => 'Bank account',
        'cash'  => 'Cash',
        'other' => 'Other',
    ];

    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'opening_balance' => 'float',
        'opened_on'       => '?datetime',
        'checked_on'      => '?datetime',
        'closed_at'       => '?datetime',
    ];

    /**
     * What should be in it now. For several accounts at once, use
     * Ledger::accounts().
     */
    public function getBalance(): float
    {
        return $this->relation('balance', fn () => (new Ledger($this->organisation_id))->balances()[$this->id] ?? 0.0);
    }

    public function getTypeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getIcon(): string
    {
        return match ($this->type) {
            'mpesa' => 'phone',
            'bank'  => 'bank',
            'cash'  => 'cash-stack',
            default => 'wallet2',
        };
    }

    /**
     * How money usually gets into this kind of account (Payment::METHODS).
     */
    public function getMethod(): string
    {
        return in_array($this->type, ['mpesa', 'bank', 'cash'], true) ? $this->type : 'card';
    }
}
