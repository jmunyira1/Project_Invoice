<?php

namespace App\Entities;

use App\Models\DocumentLineModel;
use App\Models\OrganisationModel;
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
        'project_id'      => '?integer',
        'payment_id'      => '?integer',
        'template_id'     => '?integer',
        'issue_date'      => '?datetime',
        'due_date'        => '?datetime',
        'sent_at'         => '?datetime',
    ];

    // ── Relations ──────────────────────────────────────────────────

    public function getOrganisation(): ?Organisation
    {
        return $this->relation('organisation', fn () => $this->organisation_id
            ? model(OrganisationModel::class)->find($this->organisation_id)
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
     * Payments recorded against this document.
     *
     * @return list<Payment>
     */
    public function getPayments(): array
    {
        return $this->relation('payments', fn () => $this->id
            ? model(PaymentModel::class)->where('document_id', $this->id)->orderBy('id')->findAll()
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
        return self::sum($this->getPayments(), 'amount');
    }

    public function getBalance(): float
    {
        return round($this->getTotal() - $this->getTotalPaid(), 2);
    }

    // ── Labels ─────────────────────────────────────────────────────

    public function getTypeIcon(): string
    {
        return match ($this->type) {
            'quote'         => 'file-text',
            'receipt'       => 'check-circle',
            'delivery_note' => 'truck',
            'statement'     => 'list',
            default         => 'file',
        };
    }

    public function getTypeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getDocumentTitle(): string
    {
        return $this->getIsTaxInvoice() ? 'Tax Invoice' : $this->getTypeLabel();
    }

    public function getStatusBadge(): string
    {
        if ($this->sent_at) {
            return $this->getBalance() <= 0 ? 'success' : 'warning';
        }

        return 'secondary';
    }

    public function getStatusLabel(): string
    {
        if ($this->sent_at) {
            return $this->getBalance() <= 0 ? 'Paid' : 'Sent';
        }

        return 'Draft';
    }
}
