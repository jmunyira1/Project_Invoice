<?php

namespace App\Models;

use App\Entities\RepeatExpense;
use CodeIgniter\Model;

class RepeatExpenseModel extends Model
{
    protected $table         = 'repeat_expenses';
    protected $returnType    = RepeatExpense::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'supplier_id',
        'category_id',
        'title',
        'amount',
        'foreign_currency',
        'foreign_amount',
        'period',
        'next_on',
        'anchor_day',
        'stopped_at',
    ];
}
