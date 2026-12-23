<?php

namespace App\Models;

use App\Entities\AccountMove;
use CodeIgniter\Model;

class AccountMoveModel extends Model
{
    protected $table         = 'account_moves';
    protected $returnType    = AccountMove::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'type',
        'from_account_id',
        'to_account_id',
        'amount',
        'fee',
        'moved_on',
        'reference',
        'description',
        'voided_at',
        'void_reason',
    ];
}
