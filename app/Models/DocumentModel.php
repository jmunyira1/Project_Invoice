<?php

namespace App\Models;

use App\Entities\Document;
use CodeIgniter\I18n\Time;
use CodeIgniter\Model;

class DocumentModel extends Model
{
    /**
     * A document's total with VAT, as Document::getTotal().
     */
    public const TOTAL = '(SELECT COALESCE(SUM(l.total_price + ROUND(l.total_price * l.tax_rate / 100, 2)), 0) FROM document_lines l WHERE l.document_id = documents.id)';

    /**
     * What has been paid of an invoice, as Document::getTotalPaid().
     */
    public const PAID = '(SELECT COALESCE(SUM(a.amount), 0) FROM payment_allocations a WHERE a.document_id = documents.id)';

    /**
     * What a list of documents can be narrowed down to, see withStatus().
     */
    public const STATUSES = [
        'draft'     => 'Drafts, not sent yet',
        'unpaid'    => 'Unpaid invoices',
        'overdue'   => 'Overdue invoices',
        'paid'      => 'Paid invoices',
        'waiting'   => 'Quotes waiting for an answer',
        'accepted'  => 'Accepted quotes without an invoice',
        'no_etims'  => 'Invoices without an eTIMS number',
        'cancelled' => 'Cancelled',
    ];

    protected $table         = 'documents';
    protected $returnType    = Document::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'client_id',
        'project_id',
        'payment_id',
        'source_id',
        'template_id',
        'type',
        'number',
        'issue_date',
        'due_date',
        'notes',
        'file_path',
        'sent_at',
        'accepted',
        'answered_at',
        'reminded_at',
        'share_token',
        'etims_number',
        'etims_link',
        'voided_at',
        'void_reason',
    ];

    /**
     * Only documents that stand like this (one of STATUSES).
     */
    public function withStatus(string $status): static
    {
        $sent    = 'documents.sent_at IS NOT NULL AND documents.voided_at IS NULL';
        $invoice = "documents.type = 'invoice' AND {$sent}";
        $quote   = "documents.type = 'quote' AND {$sent}";
        $unpaid  = $invoice . ' AND ' . self::TOTAL . ' > ' . self::PAID;

        $condition = match ($status) {
            'draft'     => 'documents.sent_at IS NULL AND documents.voided_at IS NULL',
            'unpaid'    => $unpaid,
            'overdue'   => $unpaid . ' AND documents.due_date < ' . $this->db->escape(Time::today()->toDateString()),
            'paid'      => $invoice . ' AND ' . self::TOTAL . ' <= ' . self::PAID,
            'waiting'   => $quote . ' AND documents.accepted IS NULL',
            // Invoices for a project are made from the project, not from its quote.
            'accepted'  => $quote . " AND documents.accepted = 1 AND NOT EXISTS (SELECT 1 FROM documents i WHERE i.type = 'invoice'
                AND i.voided_at IS NULL AND (i.source_id = documents.id OR i.project_id = documents.project_id))",
            'no_etims'  => $invoice . " AND COALESCE(documents.etims_number, '') = ''",
            'cancelled' => 'documents.voided_at IS NOT NULL',
            default     => null,
        };

        return $condition === null ? $this : $this->where("({$condition})", null, false);
    }

    /**
     * Only invoices that clients still have to pay: sent, not cancelled and
     * not fully paid. The longest due come first. What is left of each is
     * selected as `owed`.
     */
    public function unpaid(int $organisationId): static
    {
        return $this->select('documents.*')
            ->select(self::TOTAL . ' - ' . self::PAID . ' AS owed', false)
            ->where('documents.organisation_id', $organisationId)
            ->where('documents.type', 'invoice')
            ->where('documents.sent_at IS NOT NULL')
            ->where('documents.voided_at', null)
            ->where(self::TOTAL . ' > ' . self::PAID, null, false)
            ->orderBy('COALESCE(documents.due_date, documents.issue_date), documents.id', '', false);
    }

    /**
     * What clients still have to pay on their invoices, by client id.
     *
     * @return array<int, float>
     */
    public function owedByClient(int $organisationId): array
    {
        $rows = $this->builder()
            ->select('client_id, SUM(' . self::TOTAL . ' - ' . self::PAID . ') AS owed', false)
            ->where('organisation_id', $organisationId)->where('type', 'invoice')
            ->where('sent_at IS NOT NULL')->where('voided_at', null)
            ->groupBy('client_id')->get()->getResultArray();

        return array_filter(array_map(static fn ($owed): float => round((float) $owed, 2), array_column($rows, 'owed', 'client_id')));
    }
}
