<?php

namespace App\Entities;

/**
 * A snapshot of a deliverable at the moment the document was created.
 */
class DocumentLine extends BaseEntity
{
    protected $casts = [
        'id'          => '?integer',
        'document_id' => '?integer',
        'quantity'    => 'float',
        'unit_price'  => 'float',
        'total_price' => 'float',
        'tax_rate'    => 'float',
        'sort_order'  => 'integer',
    ];

    public function getTaxAmount(): float
    {
        return round($this->total_price * ($this->tax_rate / 100), 2);
    }

    public function getTotalWithTax(): float
    {
        return round($this->total_price + $this->getTaxAmount(), 2);
    }
}
