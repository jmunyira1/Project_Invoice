<?php

namespace App\Entities;

use App\Models\DocumentModel;
use App\Models\InstallmentModel;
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
        'deposit'      => 'Deposit',
        'part_payment' => 'Part Payment',
        'balance'      => 'Balance',
        'installment'  => 'Installment',
        'refund'       => 'Refund',
    ];

    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => '?integer',
        'project_id'      => '?integer',
        'document_id'     => '?integer',
        'installment_id'  => '?integer',
        'amount'          => 'float',
        'paid_on'         => '?datetime',
    ];

    public function getProject(): ?Project
    {
        return $this->relation('project', fn () => $this->project_id
            ? model(ProjectModel::class)->find($this->project_id)
            : null);
    }

    public function getDocument(): ?Document
    {
        return $this->relation('document', fn () => $this->document_id
            ? model(DocumentModel::class)->find($this->document_id)
            : null);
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
            ? model(DocumentModel::class)->where('payment_id', $this->id)->where('type', 'receipt')->first()
            : null);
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
            'balance'     => 'success',
            'installment' => 'info',
            'refund'      => 'danger',
            default       => 'secondary',
        };
    }
}
