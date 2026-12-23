<?php

namespace App\Libraries;

use App\Entities\Document;
use App\Entities\DocumentLine;
use App\Entities\Organisation;
use App\Entities\Payment;
use App\Entities\PaymentAllocation;
use App\Models\DocumentLineModel;
use App\Models\DocumentModel;
use App\Models\ProjectModel;
use CodeIgniter\I18n\Time;

/**
 * Makes an organisation's documents, with their number and lines, and sends
 * them on their way.
 */
class DocumentWriter
{
    public function __construct(private readonly Organisation $org)
    {
    }

    /**
     * A new draft. What is not given gets the organisation's usual value.
     *
     * @param array<string, mixed>       $data  client_id and type, and maybe project_id, issue_date ...
     * @param list<array<string, mixed>> $lines name, quantity, unit_price ...; see rows()
     */
    public function create(array $data, array $lines): Document
    {
        $data['issue_date']  ??= Time::today()->toDateString();
        $data['template_id'] ??= $this->org->templateId();

        if (! array_key_exists('due_date', $data)) {
            $data['due_date'] = $this->org->dueDate($data['type'], $data['issue_date']);
        }
        if (! array_key_exists('notes', $data) && $data['type'] === 'invoice') {
            $data['notes'] = $this->org->invoice_notes;
        }

        $documents = model(DocumentModel::class);
        $db        = db_connect();
        $db->transStart();
        // One at a time, or two documents could get the same number.
        $db->query('SELECT id FROM organisations WHERE id = ? FOR UPDATE', [$this->org->id]);
        $id = $documents->insert($data + [
            'organisation_id' => $this->org->id,
            'number'          => $this->org->nextDocumentNumber($data['type']),
        ]);
        $this->writeLines($id, $lines);
        $db->transComplete();

        return $documents->find($id);
    }

    /**
     * Change a draft.
     *
     * @param array<string, mixed>       $data
     * @param list<array<string, mixed>> $lines
     */
    public function update(Document $document, array $data, array $lines): void
    {
        $db = db_connect();
        $db->transStart();
        model(DocumentModel::class)->update($document->id, $data);
        model(DocumentLineModel::class)->where('document_id', $document->id)->delete();
        $this->writeLines($document->id, $lines);
        $db->transComplete();
    }

    /**
     * A new draft with the same lines: an invoice from a quote, a delivery
     * note from an invoice, or a corrected copy.
     */
    public function copy(Document $document, string $type): Document
    {
        $lines = array_map(static fn (DocumentLine $line): array => $line->toRawArray(), $document->lines);

        if ($type === 'delivery_note') { // what was delivered, not what it cost
            $lines = array_values(array_filter($lines, static fn (array $line): bool => $line['total_price'] >= 0));
            $lines = array_map(static fn (array $line): array => ['unit_price' => 0, 'unit_cost' => null] + $line, $lines);
        }

        return $this->create([
            'type'        => $type,
            'client_id'   => $document->client_id,
            'project_id'  => $document->project_id,
            'source_id'   => $document->id,
            'template_id' => $document->template_id,
        ] + ($type === $document->type ? ['notes' => $document->notes] : []), $lines);
    }

    /**
     * The receipt for a payment. It is issued the moment it is made.
     */
    public function receipt(Payment $payment): Document
    {
        return $this->create([
            'type'       => 'receipt',
            'client_id'  => $payment->client_id,
            'project_id' => $payment->project_id,
            'payment_id' => $payment->id,
            'issue_date' => $payment->paid_on->toDateString(),
            'sent_at'    => Time::now()->toDateTimeString(),
        ], []);
    }

    /**
     * The client has (or is about to get) the document: from now on it counts,
     * and it can no longer be changed. An invoice is paid with the client's
     * credit, as far as that goes. Returns how much credit was used.
     */
    public function send(Document $document): float
    {
        if ($document->sent_at !== null || $document->voided_at !== null) {
            return 0.0;
        }

        $document->sent_at = Time::now()->toDateTimeString();
        model(DocumentModel::class)->update($document->id, ['sent_at' => Time::now()->toDateTimeString()]);

        if ($document->project_id !== null) {
            match ($document->type) {
                'quote'   => $this->moveProject($document->project_id, ['draft'], 'quoted'),
                'invoice' => $this->moveProject($document->project_id, ['draft', 'quoted'], 'active'),
                default   => null,
            };
        }

        $used = $document->type === 'invoice' ? (new Settlement())->useCredit($document) : 0.0;
        $document->unsetRelation('allocations');

        return $used;
    }

    /**
     * A draft as it will be once it is sent, without sending it: to have the
     * PDF ready before the client gets it.
     */
    public function asSent(Document $draft): Document
    {
        $sent          = clone $draft;
        $sent->sent_at = Time::now()->toDateTimeString();
        $credit        = $draft->type === 'invoice' ? min((new Settlement())->creditFor($draft), $draft->total) : 0.0;

        return $sent->setRelation('allocations', $credit > 0
            ? [new PaymentAllocation(['document_id' => $draft->id, 'payment_id' => 0, 'amount' => $credit])]
            : []);
    }

    /**
     * The client's answer to a quote.
     */
    public function answer(Document $quote, ?bool $accepted): void
    {
        model(DocumentModel::class)->update($quote->id, [
            'accepted'    => $accepted === null ? null : (int) $accepted,
            'answered_at' => $accepted === null ? null : Time::now()->toDateTimeString(),
        ]);

        if ($accepted && $quote->project_id !== null) {
            $this->moveProject($quote->project_id, ['draft', 'quoted'], 'active');
        }
    }

    /**
     * @param list<string> $from
     */
    private function moveProject(int $projectId, array $from, string $to): void
    {
        model(ProjectModel::class)->where('id', $projectId)->whereIn('status', $from)->set('status', $to)->update();
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private function writeLines(int $documentId, array $lines): void
    {
        $rows = [];

        foreach (array_values($lines) as $i => $line) {
            $quantity = (float) ($line['quantity'] ?? 1);
            $price    = round((float) $line['unit_price'], 2);
            $rows[]   = [
                'document_id'     => $documentId,
                'item_id'         => $line['item_id'] ?? null,
                'subscription_id' => $line['subscription_id'] ?? null,
                'name'            => $line['name'],
                'description'     => $line['description'] ?? null,
                'quantity'        => $quantity,
                'unit_price'      => $price,
                'unit_cost'       => $line['unit_cost'] ?? null,
                'total_price'     => round($quantity * $price, 2),
                'tax_rate'        => $this->org->effectiveTaxRate(isset($line['tax_rate']) ? (float) $line['tax_rate'] : null),
                'sort_order'      => $i,
            ];
        }

        if ($rows !== []) {
            model(DocumentLineModel::class)->insertBatch($rows);
        }
    }
}
