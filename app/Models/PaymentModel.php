<?php

namespace App\Models;

use App\Entities\Payment;
use CodeIgniter\Model;

class PaymentModel extends Model
{
    protected $table         = 'payments';
    protected $returnType    = Payment::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'project_id',
        'document_id',
        'installment_id',
        'kind',
        'amount',
        'method',
        'reference',
        'paid_on',
        'notes',
    ];
}
