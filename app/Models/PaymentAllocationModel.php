<?php

namespace App\Models;

use App\Entities\PaymentAllocation;
use CodeIgniter\Model;

/**
 * Which part of which payment pays which invoice. Only App\Libraries\Settlement
 * changes these.
 */
class PaymentAllocationModel extends Model
{
    protected $table         = 'payment_allocations';
    protected $returnType    = PaymentAllocation::class;
    protected $allowedFields = [
        'payment_id',
        'document_id',
        'amount',
    ];
}
