<?php

namespace App\Models;

use App\Entities\ExpenseCategory;
use CodeIgniter\Model;

class ExpenseCategoryModel extends Model
{
    protected $table         = 'expense_categories';
    protected $returnType    = ExpenseCategory::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'name',
        'is_direct',
        'code',
    ];
}
