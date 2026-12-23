<?php

namespace App\Entities;

/**
 * Something the business sells, with its usual price and what it costs.
 */
class Item extends BaseEntity
{
    public const TYPES = [
        'service' => 'Service',
        'product' => 'Product',
    ];

    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'unit_price'      => 'float',
        'unit_cost'       => '?float',
        'tax_rate'        => '?float',
    ];

    public function getTypeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /**
     * What one brings in, or null when its cost is not known.
     */
    public function getMargin(): ?float
    {
        return $this->unit_cost === null ? null : round($this->unit_price - $this->unit_cost, 2);
    }
}
