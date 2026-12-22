<?php

namespace App\Models;

use App\Entities\Deliverable;
use CodeIgniter\Model;

class DeliverableModel extends Model
{
    protected $table         = 'deliverables';
    protected $returnType    = Deliverable::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'project_id',
        'name',
        'description',
        'quantity',
        'unit_price',
        'tax_rate',
    ];
}
