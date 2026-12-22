<?php

namespace App\Entities;

class Deliverable extends BaseEntity
{
    protected $casts = [
        'id'         => '?integer',
        'project_id' => 'integer',
        'quantity'   => 'float',
        'unit_price' => 'float',
        'tax_rate'   => '?float',
    ];

    /**
     * Total price: computed, not stored.
     */
    public function getTotalPrice(): float
    {
        return $this->quantity * $this->unit_price;
    }
}
