<?php

namespace App\Models;

use App\Entities\ExpensePayment;
use CodeIgniter\Model;

class ExpensePaymentModel extends Model
{
    protected $table         = 'expense_payments';
    protected $returnType    = ExpensePayment::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'expense_id',
        'account_id',
        'amount',
        'withheld',
        'fee',
        'reference',
        'paid_on',
        'voided_at',
        'void_reason',
    ];
}
