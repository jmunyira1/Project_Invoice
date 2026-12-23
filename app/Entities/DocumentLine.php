<?php

namespace App\Entities;

/**
 * A snapshot of a deliverable at the moment the document was created.
 */
class DocumentLine extends BaseEntity
{
    /**
     * The name of a line that is a discount (its amount is negative).
     */
    public const DISCOUNT = 'Discount';

    protected $casts = [
        'id'          => '?integer',
        'document_id' => '?integer',
        'item_id'     => '?integer',
        'quantity'    => 'float',
        'unit_price'  => 'float',
        'unit_cost'   => '?float',
        'total_price' => 'float',
        'tax_rate'    => 'float',
        'sort_order'  => 'integer',
    ];

    public function getIsDiscount(): bool
    {
        return $this->name === self::DISCOUNT && $this->total_price < 0;
    }

    public function getTaxAmount(): float
    {
        return round($this->total_price * ($this->tax_rate / 100), 2);
    }

    public function getTotalWithTax(): float
    {
        return round($this->total_price + $this->getTaxAmount(), 2);
    }
}
