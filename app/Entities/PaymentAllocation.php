<?php

namespace App\Entities;

use App\Models\DocumentModel;
use App\Models\PaymentModel;

/**
 * The part of a payment that pays an invoice.
 */
class PaymentAllocation extends BaseEntity
{
    protected $casts = [
        'id'          => '?integer',
        'payment_id'  => 'integer',
        'document_id' => 'integer',
        'amount'      => 'float',
    ];

    public function getPayment(): ?Payment
    {
        return $this->relation('payment', fn () => model(PaymentModel::class)->find($this->payment_id));
    }

    public function getDocument(): ?Document
    {
        return $this->relation('document', fn () => model(DocumentModel::class)->find($this->document_id));
    }
}
