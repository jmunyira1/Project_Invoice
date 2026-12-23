<?php

namespace App\Models;

use App\Entities\DocumentLine;
use CodeIgniter\Model;

class DocumentLineModel extends Model
{
    protected $table         = 'document_lines';
    protected $returnType    = DocumentLine::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'document_id',
        'item_id',
        'subscription_id',
        'name',
        'description',
        'quantity',
        'unit_price',
        'unit_cost',
        'total_price',
        'tax_rate',
        'sort_order',
    ];
}
