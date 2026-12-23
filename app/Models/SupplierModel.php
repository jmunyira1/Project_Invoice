<?php

namespace App\Models;

use App\Entities\Supplier;
use CodeIgniter\Model;

class SupplierModel extends Model
{
    protected $table         = 'suppliers';
    protected $returnType    = Supplier::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'name',
        'type',
        'phone',
        'email',
        'kra_pin',
        'pay_to',
        'notes',
    ];
}
