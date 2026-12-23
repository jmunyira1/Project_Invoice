<?php

namespace App\Entities;

use App\Libraries\ClientStatement;
use App\Models\ClientModel;
use App\Models\DocumentLineModel;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;
use App\Models\OrganisationModel;
use App\Models\PaymentAllocationModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use App\Models\TemplateModel;

class Document extends BaseEntity
{
    public const TYPES = [
        'quote'         => 'Quote',
        'invoice'       => 'Invoice',
        'receipt'       => 'Receipt',
        'delivery_note' => 'Delivery Note',
        'statement'     => 'Statement',
    ];

    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => '?integer',
        'client_id'       => '?integer',
        'project_id'      => '?integer',
        'payment_id'      => '?integer',
        'source_id'       => '?integer',
        'template_id'     => '?integer',
        'issue_date'      => '?datetime',
        'due_date'        => '?datetime',
        'sent_at'         => '?datetime',
        'accepted'        => '?integer',
        'answered_at'     => '?datetime',
        'reminded_at'     => '?datetime',
        'voided_at'       => '?datetime',
        'owed'            => '?float',
    ];

    // ── Relations ──────────────────────────────────────────────────

    public function getOrganisation(): ?Organisation
    {
        return $this->relation('organisation', fn () => $this->organisation_id
            ? model(OrganisationModel::class)->find($this->organisation_id)
            : null);
    }

    public function getClient(): ?Client
    {
        return $this->relation('client', fn () => $this->client_id
            ? model(ClientModel::class)->find($this->client_id)
            : null);
    }

    public function getProject(): ?Project
    {
        return $this->relation('project', fn () => $this->project_id
            ? model(ProjectModel::class)->find($this->project_id)
            : null);
    }

    public function getTemplate(): ?Template
    {
        return $this->relation('template', fn () => $this->template_id
            ? model(TemplateModel::class)->find($this->template_id)
            : null);
    }

    /**
     * @return list<DocumentLine>
     */
    public function getLines(): array
    {
        return $this->relation('lines', fn () => $this->id
            ? model(DocumentLineModel::class)->where('document_id', $this->id)->orderBy('sort_order')->orderBy('id')->findAll()
            : []);
    }

    /**
     * The (parts of) payments that pay this invoice.
     *
     * @return list<PaymentAllocation>
     */
    public function getAllocations(): array
    {
        return $this->relation('allocations', fn () => $this->id
            ? model(PaymentAllocationModel::class)->where('document_id', $this->id)->where('amount !=', 0)->orderBy('id')->findAll()
            : []);
    }

    /**
     * The payment a receipt was issued for.
     */
    public function getPayment(): ?Payment
    {
        return $this->relation('payment', fn () => $this->payment_id
            ? model(PaymentModel::class)->find($this->payment_id)
            : null);
    }

    /**
     * The document this one was made from: the quote an invoice came from, or
     * the invoice that a delivery note is for.
     */
    public function getSource(): ?Document
    {
        return $this->relation('source', fn () => $this->source_id
            ? model(DocumentModel::class)->find($this->source_id)
            : null);
    }

    /**
     * What was bought for this invoice.
     *
     * @return list<Expense>
     */
    public function getExpenses(): array
    {
        return $this->relation('expenses', fn () => $this->id
            ? model(ExpenseModel::class)->where('document_id', $this->id)->where('voided_at', null)->orderBy('id')->findAll()
            : []);
    }

    // ── Money ──────────────────────────────────────────────────────

    /**
     * Net total before tax.
     */
    public function getSubtotal(): float
    {
        return round(self::sum($this->getLines(), 'total_price'), 2);
    }

    /**
     * Total VAT across all lines.
     */
    public function getTaxTotal(): float
    {
        return round(self::sum($this->getLines(), 'tax_amount'), 2);
    }

    /**
     * Grand total the client owes (net + VAT).
     */
    public function getTotal(): float
    {
        return round($this->getSubtotal() + $this->getTaxTotal(), 2);
    }

    /**
     * VAT grouped by rate, for rates above zero.
     *
     * @return list<array{rate: float, net: float, tax: float}>
     */
    public function getTaxBreakdown(): array
    {
        $groups = [];

        foreach ($this->getLines() as $line) {
            if ($line->tax_rate <= 0) {
                continue;
            }

            $key = (string) $line->tax_rate;
            $groups[$key] ??= ['rate' => $line->tax_rate, 'net' => 0.0, 'tax' => 0.0];
            $groups[$key]['net'] += $line->total_price;
            $groups[$key]['tax'] += $line->tax_amount;
        }

        return array_values($groups);
    }

    /**
     * Whether VAT actually applies to this document.
     */
    public function getHasTax(): bool
    {
        return $this->getTaxTotal() > 0;
    }

    /**
     * May this document legally be titled "Tax Invoice"?
     *
     * In Kenya that requires KRA eTIMS validation (control-unit number, serial
     * and QR). Without it a self-printed "Tax Invoice" isn't valid for the
     * buyer to claim input VAT, so we only use the title once eTIMS is on.
     * VAT is still charged and shown regardless; only the label is gated.
     */
    public function getIsTaxInvoice(): bool
    {
        return $this->type === 'invoice'
            && $this->getHasTax()
            && (bool) $this->getOrganisation()?->etims_enabled;
    }

    /**
     * The figure to list for this document: the amount received for a
     * receipt (it has no lines of its own), otherwise its total.
     */
    public function getAmount(): float
    {
        return $this->type === 'receipt' && $this->getPayment() !== null
            ? $this->getPayment()->amount
            : $this->getTotal();
    }

    public function getTotalPaid(): float
    {
        return round(self::sum($this->getAllocations(), 'amount'), 2);
    }

    /**
     * What was paid of it when this payment was recorded, that one included.
     * Receipts print this, so that they do not change with later payments.
     */
    public function paidUntil(int $paymentId): float
    {
        return round(self::sum(array_filter(
            $this->getAllocations(),
            static fn (PaymentAllocation $a): bool => $a->payment_id <= $paymentId,
        ), 'amount'), 2);
    }

    /**
     * The movements a statement of account lists (see App\Libraries\ClientStatement).
     * Such a document is only made to be printed; it is not stored.
     */
    public function getStatement(): ?ClientStatement
    {
        return $this->relation('statement', static fn () => null);
    }

    public function getBalance(): float
    {
        return $this->voided_at ? 0.0 : round($this->getTotal() - $this->getTotalPaid(), 2);
    }

    /**
     * What the lines are expected to cost, or null when no cost was entered.
     */
    public function getExpectedCost(): ?float
    {
        $known = array_filter($this->getLines(), static fn (DocumentLine $l): bool => $l->unit_cost !== null);

        return $known === [] ? null : round(self::sum($known, static fn (DocumentLine $l): float => $l->quantity * $l->unit_cost), 2);
    }

    /**
     * What was really bought for it.
     */
    public function getActualCost(): float
    {
        return round(self::sum($this->getExpenses(), 'net_cost'), 2);
    }

    // ── Where it stands ────────────────────────────────────────────

    /**
     * Not sent yet, so it can still be changed.
     */
    public function getIsDraft(): bool
    {
        return $this->sent_at === null && $this->voided_at === null;
    }

    /**
     * An invoice that is late: due before today and not fully paid.
     */
    public function getIsOverdue(): bool
    {
        return $this->type === 'invoice'
            && $this->sent_at !== null
            && is_past($this->due_date)
            && $this->getBalance() > 0;
    }

    /**
     * A quote that the client did not answer in time.
     */
    public function getIsExpired(): bool
    {
        return $this->type === 'quote' && $this->accepted === null && is_past($this->due_date);
    }

    // ── Labels ─────────────────────────────────────────────────────

    public function getTypeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getDocumentTitle(): string
    {
        return $this->getIsTaxInvoice() ? 'Tax Invoice' : $this->getTypeLabel();
    }

    public function getStatusLabel(): string
    {
        return match (true) {
            $this->voided_at !== null => 'Cancelled',
            $this->sent_at === null   => 'Draft',
            $this->type === 'invoice' => match (true) {
                $this->getBalance() <= 0   => 'Paid',
                $this->getIsOverdue()      => 'Overdue',
                $this->getTotalPaid() > 0  => 'Part paid',
                default                    => 'Unpaid',
            },
            $this->type === 'quote' => match (true) {
                $this->accepted === 1    => 'Accepted',
                $this->accepted === 0    => 'Declined',
                $this->getIsExpired()    => 'Expired',
                default                  => 'Waiting for answer',
            },
            $this->type === 'receipt' => 'Issued',
            default                   => 'Sent',
        };
    }

    public function getStatusBadge(): string
    {
        return match ($this->getStatusLabel()) {
            'Paid', 'Accepted', 'Issued'                => 'success',
            'Unpaid', 'Part paid', 'Waiting for answer' => 'warning',
            'Overdue', 'Declined'                       => 'danger',
            'Sent'                                      => 'info',
            default                                     => 'secondary',
        };
    }

    /**
     * What the due date of this kind of document means.
     */
    public function getDueLabel(): string
    {
        return $this->type === 'quote' ? 'Valid Until' : 'Due Date';
    }
}
