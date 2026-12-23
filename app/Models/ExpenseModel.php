<?php

namespace App\Models;

use App\Entities\Expense;
use CodeIgniter\Model;

class ExpenseModel extends Model
{
    /**
     * What has been paid of an expense, as Expense::getPaid().
     */
    public const PAID = '(SELECT COALESCE(SUM(y.amount + y.withheld), 0) FROM expense_payments y WHERE y.expense_id = expenses.id AND y.voided_at IS NULL)';

    protected $table         = 'expenses';
    protected $returnType    = Expense::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'project_id',
        'document_id',
        'supplier_id',
        'category_id',
        'repeat_expense_id',
        'title',
        'amount',
        'tax_amount',
        'foreign_currency',
        'foreign_amount',
        'incurred_on',
        'due_on',
        'reference',
        'etims_number',
        'receipt_path',
        'receipt_name',
        'notes',
        'voided_at',
        'void_reason',
    ];

    /**
     * Only expenses that still have to be paid (in full), the most urgent
     * first. What is left is selected as `owed`.
     */
    public function unpaid(int $organisationId): static
    {
        return $this->select('expenses.*')
            ->select('expenses.amount - ' . self::PAID . ' AS owed', false)
            ->whereUnpaid($organisationId)
            ->mostUrgentFirst();
    }

    public function whereUnpaid(int $organisationId): static
    {
        return $this->where('expenses.organisation_id', $organisationId)
            ->where('expenses.voided_at', null)
            ->where('expenses.amount > ' . self::PAID, null, false);
    }

    public function mostUrgentFirst(): static
    {
        return $this->orderBy('COALESCE(expenses.due_on, expenses.incurred_on), expenses.id', '', false);
    }
}
