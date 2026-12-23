<?php

namespace App\Entities;

use App\Libraries\RepeatPeriod;
use App\Models\ClientModel;

/**
 * A service that a client pays for every month or year.
 */
class Subscription extends BaseEntity
{
    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'client_id'       => 'integer',
        'item_id'         => '?integer',
        'quantity'        => 'float',
        'unit_price'      => 'float',
        'unit_cost'       => '?float',
        'tax_rate'        => '?float',
        'next_on'         => '?datetime',
        'anchor_day'      => 'integer',
        'days_before'     => 'integer',
    ];

    public function getClient(): ?Client
    {
        return $this->relation('client', fn () => model(ClientModel::class)->find($this->client_id));
    }

    public function getPrice(): float
    {
        return round($this->quantity * $this->unit_price, 2);
    }

    /**
     * What it brings in per month, whatever the period.
     */
    public function getMonthlyPrice(): float
    {
        return round($this->getPrice() / RepeatPeriod::MONTHS[$this->period], 2);
    }

    public function getPeriodLabel(): string
    {
        return RepeatPeriod::LABELS[$this->period] ?? (string) $this->period;
    }

    public function getStatusBadge(): string
    {
        return match ($this->status) {
            'active' => 'success',
            'paused' => 'warning',
            default  => 'secondary',
        };
    }
}
