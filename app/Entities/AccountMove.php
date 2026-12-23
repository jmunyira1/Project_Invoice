<?php

namespace App\Entities;

/**
 * Money that moves without being a client's payment or an expense.
 */
class AccountMove extends BaseEntity
{
    /**
     * Type => [label, where the money goes, explanation].
     */
    public const TYPES = [
        'transfer'     => ['Move between accounts', 'both', 'For example M-Pesa to bank, or cash withdrawn. Not income and not an expense.'],
        'owner_in'     => ['Money I put in', 'in', 'Your own money added to the business. Not income.'],
        'owner_out'    => ['Money I took out', 'out', 'What you pay yourself. Not a business expense.'],
        'other_in'     => ['Other income', 'in', 'Income that is not from an invoice, such as interest, a commission or a refund from a supplier.'],
        'loan_in'      => ['Loan received', 'in', 'Borrowed money. Not income: it has to be paid back.'],
        'loan_out'     => ['Loan paid back', 'out', 'The part of the loan you paid back. Record interest as an expense.'],
        'tax'          => ['Tax paid to KRA', 'out', 'Income tax, turnover tax or VAT that you paid for the business.'],
        'tax_withheld' => ['Tax kept back, paid to KRA', 'out', 'Tax you kept back when paying a freelancer, now passed on to KRA.'],
        'correction'   => ['Balance correction', 'either', 'Made when you check a balance and it is different.'],
    ];

    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'from_account_id' => '?integer',
        'to_account_id'   => '?integer',
        'amount'          => 'float',
        'fee'             => 'float',
        'moved_on'        => '?datetime',
        'voided_at'       => '?datetime',
    ];

    public function getTypeLabel(): string
    {
        return self::label((string) $this->type);
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type][0] ?? ucfirst(str_replace('_', ' ', $type));
    }
}
