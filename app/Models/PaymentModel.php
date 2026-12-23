<?php

namespace App\Models;

use App\Entities\Payment;
use CodeIgniter\Model;

class PaymentModel extends Model
{
    /**
     * The part of a payment that no invoice has used and that was not given
     * back: the client's credit. A refund that belongs to no payment in
     * particular (only from before refunds were linked) is negative credit.
     */
    public const UNUSED = "IF(payments.refund_of IS NOT NULL, 0,
        IF(payments.kind = 'refund', -1, 1) * (payments.amount + payments.withheld)
        - COALESCE((SELECT SUM(r.amount) FROM payments r WHERE r.refund_of = payments.id AND r.voided_at IS NULL), 0)
        - COALESCE((SELECT SUM(a.amount) FROM payment_allocations a WHERE a.payment_id = payments.id), 0))";

    protected $table         = 'payments';
    protected $returnType    = Payment::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'client_id',
        'project_id',
        'installment_id',
        'account_id',
        'refund_of',
        'kind',
        'amount',
        'withheld',
        'certificate',
        'method',
        'reference',
        'paid_on',
        'notes',
        'voided_at',
        'void_reason',
    ];

    /**
     * Select the numbers of the invoices each payment paid as `invoice_numbers`.
     */
    public function withInvoiceNumbers(): static
    {
        return $this->select('payments.*')->select("(SELECT GROUP_CONCAT(d.number ORDER BY a.id SEPARATOR ', ')
            FROM payment_allocations a JOIN documents d ON d.id = a.document_id
            WHERE a.payment_id = payments.id AND a.amount > 0) AS invoice_numbers", false);
    }

    /**
     * Payments that count, each with what is left of it as `unused`.
     */
    public function withUnused(): static
    {
        return $this->select('payments.*')->select(self::UNUSED . ' AS unused', false)->where('payments.voided_at', null);
    }
}
