<?php

namespace App\Models;

use App\Entities\Installment;
use CodeIgniter\Model;

class InstallmentModel extends Model
{
    protected $table         = 'installments';
    protected $returnType    = Installment::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'project_id',
        'document_id',
        'label',
        'amount',
        'due_date',
        'status',
        'sort_order',
    ];
}
