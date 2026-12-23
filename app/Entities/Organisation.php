<?php

namespace App\Entities;

use App\Models\AccountModel;
use App\Models\DocumentModel;
use App\Models\TemplateModel;
use CodeIgniter\I18n\Time;
use DateTimeImmutable;

class Organisation extends BaseEntity
{
    protected $casts = [
        'id'                  => '?integer',
        'vat_registered'      => 'boolean',
        'default_tax_rate'    => 'float',
        'etims_enabled'       => 'boolean',
        'default_template_id' => '?integer',
        'invoice_due_days'    => 'integer',
        'quote_valid_days'    => 'integer',
        'money_since'         => '?datetime',
    ];

    /**
     * The tax rate to apply to a new line, resolving a per-item override
     * against the org default. Returns 0 when the org is not VAT registered.
     */
    public function effectiveTaxRate(?float $itemRate = null): float
    {
        if (! $this->vat_registered) {
            return 0.0;
        }

        return $itemRate ?? (float) $this->default_tax_rate;
    }

    public function getDefaultTemplate(): ?Template
    {
        return $this->relation('defaultTemplate', fn () => $this->default_template_id
            ? model(TemplateModel::class)->find($this->default_template_id)
            : null);
    }

    /**
     * The accounts that clients can pay into, with how to do that.
     *
     * @return list<Account>
     */
    public function getPayToAccounts(): array
    {
        return $this->relation('payToAccounts', fn () => $this->id
            ? model(AccountModel::class)->where('organisation_id', $this->id)->where('closed_at', null)
                ->where('pay_to IS NOT NULL')->where('pay_to !=', '')->orderBy('id')->findAll()
            : []);
    }

    /**
     * The template for a new document: the default one, or else the first.
     */
    public function templateId(): int
    {
        return $this->default_template_id ?? model(TemplateModel::class)->orderBy('slug')->first()->id;
    }

    /**
     * When a document issued on this day is due (or a quote stops being valid).
     */
    public function dueDate(string $type, string $issueDate): ?string
    {
        $days = match ($type) {
            'invoice' => $this->invoice_due_days,
            'quote'   => $this->quote_valid_days,
            default   => null,
        };

        return $days === null ? null : (new DateTimeImmutable("{$issueDate} +{$days} days"))->format('Y-m-d');
    }

    /**
     * The currency symbol for display.
     */
    public function getCurrencySymbol(): string
    {
        return match ($this->currency) {
            'USD'   => '$',
            'GBP'   => '£',
            'EUR'   => '€',
            default => (string) $this->currency,
        };
    }

    /**
     * The next document number for a type, e.g. INV-2501-001, QT-2501-002.
     * The sequence counts this organisation's documents of that type created
     * this month, and skips numbers already taken (after a deletion the count
     * alone would repeat one).
     */
    public function nextDocumentNumber(string $type): string
    {
        $prefix = match ($type) {
            'quote'         => 'QT',
            'invoice'       => 'INV',
            'receipt'       => 'REC',
            'delivery_note' => 'DN',
            'statement'     => 'ST',
            default         => strtoupper(substr($type, 0, 3)),
        };

        $documents = model(DocumentModel::class);
        $now       = Time::now();
        $start     = $now->format('Y-m-01 00:00:00');
        $sequence  = $documents
            ->where('organisation_id', $this->id)
            ->where('type', $type)
            ->where('created_at >=', $start)
            ->where('created_at <', Time::parse($start)->addMonths(1)->toDateTimeString())
            ->countAllResults();

        do {
            $sequence++;
            $number = $prefix . '-' . $now->format('ym') . '-' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $taken  = $documents->where('organisation_id', $this->id)->where('number', $number)->countAllResults() > 0;
        } while ($taken);

        return $number;
    }
}
