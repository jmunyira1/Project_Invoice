<?php

namespace App\Models;

use App\Entities\Cost;
use CodeIgniter\Model;

class CostModel extends Model
{
    protected $table         = 'costs';
    protected $returnType    = Cost::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'project_id',
        'title',
        'amount',
        'incurred_on',
        'notes',
    ];
}
