<?php

namespace App\Models;

use App\Entities\Account;
use CodeIgniter\Model;

class AccountModel extends Model
{
    protected $table         = 'accounts';
    protected $returnType    = Account::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'name',
        'type',
        'opening_balance',
        'opened_on',
        'pay_to',
        'checked_on',
        'closed_at',
    ];
}
