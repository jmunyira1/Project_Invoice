<?php

namespace App\Models;

use App\Entities\Subscription;
use CodeIgniter\Model;

class SubscriptionModel extends Model
{
    protected $table         = 'subscriptions';
    protected $returnType    = Subscription::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'client_id',
        'item_id',
        'name',
        'description',
        'quantity',
        'unit_price',
        'unit_cost',
        'tax_rate',
        'period',
        'next_on',
        'anchor_day',
        'days_before',
        'status',
        'notes',
    ];
}
