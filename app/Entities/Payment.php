<?php

namespace App\Entities;

use App\Models\AccountModel;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentAllocationModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;

class Payment extends BaseEntity
{
    public const METHODS = [
        'mpesa'  => 'M-Pesa',
        'cash'   => 'Cash',
        'bank'   => 'Bank Transfer',
        'cheque' => 'Cheque',
        'card'   => 'Card',
    ];
    public const KINDS = [
        'full'         => 'Full Payment',
        'deposit'      => 'Deposit',
        'part_payment' => 'Part Payment',
        'balance'      => 'Balance',
        'installment'  => 'Installment',
        'refund'       => 'Refund',
    ];

    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => '?integer',
        'client_id'       => '?integer',
        'project_id'      => '?integer',
        'installment_id'  => '?integer',
        'account_id'      => '?integer',
        'refund_of'       => '?integer',
        'amount'          => 'float',
        'withheld'        => 'float',
        'unused'          => '?float',
        'paid_on'         => '?datetime',
        'voided_at'       => '?datetime',
    ];

    public function getClient(): ?Client
    {
        return $this->relation('client', fn () => $this->client_id
            ? model(ClientModel::class)->find($this->client_id)
            : null);
    }

    public function getProject(): ?Project
    {
        return $this->relation('project', fn () => $this->project_id
            ? model(ProjectModel::class)->find($this->project_id)
            : null);
    }

    /**
     * The account the money went into (or a refund came from). Payments from
     * before there were accounts have none.
     */
    public function getAccount(): ?Account
    {
        return $this->relation('account', fn () => $this->account_id
            ? model(AccountModel::class)->find($this->account_id)
            : null);
    }

    /**
     * What it paid: (parts of) invoices.
     *
     * @return list<PaymentAllocation>
     */
    public function getAllocations(): array
    {
        return $this->relation('allocations', fn () => $this->id
            ? model(PaymentAllocationModel::class)->where('payment_id', $this->id)->where('amount !=', 0)->orderBy('id')->findAll()
            : []);
    }

    /**
     * How much of this payment was given back to the client.
     */
    public function getRefunded(): float
    {
        return round(self::sum($this->getRefunds(), 'amount'), 2);
    }

    public function getInstallment(): ?Installment
    {
        return $this->relation('installment', fn () => $this->installment_id
            ? model(InstallmentModel::class)->find($this->installment_id)
            : null);
    }

    /**
     * The receipt issued for this payment, if any.
     */
    public function getReceipt(): ?Document
    {
        return $this->relation('receipt', fn () => $this->id
            ? model(DocumentModel::class)->where('payment_id', $this->id)->where('type', 'receipt')->where('voided_at', null)->first()
            : null);
    }

    /**
     * The refunds of this payment that count.
     *
     * @return list<Payment>
     */
    public function getRefunds(): array
    {
        return $this->relation('refunds', fn () => $this->id
            ? model(PaymentModel::class)->where('refund_of', $this->id)->where('voided_at', null)->orderBy('id')->findAll()
            : []);
    }

    /**
     * What is left of it for another invoice: the client's credit.
     */
    public function getCredit(): float
    {
        if ($this->voided_at !== null || $this->refund_of !== null) {
            return 0.0;
        }

        return round($this->getSignedValue() - $this->getRefunded() - self::sum($this->getAllocations(), 'amount'), 2);
    }

    public function isRefund(): bool
    {
        return $this->kind === 'refund';
    }

    /**
     * What it settles: the money received and the tax the client kept back.
     */
    public function getValue(): float
    {
        return round($this->amount + $this->withheld, 2);
    }

    /**
     * The same, as a minus for a refund.
     */
    public function getSignedValue(): float
    {
        return $this->isRefund() ? -$this->getValue() : $this->getValue();
    }

    public function getMethodLabel(): string
    {
        return self::METHODS[$this->method] ?? ucfirst((string) $this->method);
    }

    public function getKindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst(str_replace('_', ' ', (string) $this->kind));
    }

    public function getKindBadge(): string
    {
        return match ($this->kind) {
            'deposit'     => 'primary',
            'balance',
            'full'        => 'success',
            'installment' => 'info',
            'refund'      => 'danger',
            default       => 'secondary',
        };
    }
}
