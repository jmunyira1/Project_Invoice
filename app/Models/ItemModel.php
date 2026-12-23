<?php

namespace App\Models;

use App\Entities\Item;
use CodeIgniter\Model;

class ItemModel extends Model
{
    protected $table         = 'items';
    protected $returnType    = Item::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'type',
        'name',
        'description',
        'unit_price',
        'unit_cost',
        'tax_rate',
    ];
}
