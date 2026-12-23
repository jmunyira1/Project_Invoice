<?php

namespace App\Libraries;

use App\Entities\Client;
use App\Entities\Document;
use App\Entities\Organisation;
use App\Models\DocumentModel;
use App\Models\PaymentModel;
use CodeIgniter\I18n\Time;

/**
 * A client's statement of account: what was invoiced and paid in a period, and
 * the balance after each. Below zero, the client has paid in advance.
 *
 * Only invoices that were sent count, and nothing that was cancelled.
 */
class ClientStatement
{
    public readonly float $opening;
    public readonly float $closing;
    public readonly string $period;

    /**
     * @var list<object{day: Time, text: string, charged: float, paid: float, balance: float, document: Document|null, payment: \App\Entities\Payment|null}>
     */
    public readonly array $rows;

    public function __construct(private readonly Client $client, public readonly string $from, public readonly string $to)
    {
        $balance = 0.0;
        $opening = 0.0;
        $rows    = [];

        foreach ($this->movements() as $row) {
            $day = $row->day->toDateString();

            if ($day > $to) {
                break;
            }

            $balance = round($balance + $row->charged - $row->paid, 2);

            if ($day < $from) {
                $opening = $balance;

                continue;
            }

            $row->balance = $balance;
            $rows[]       = $row;
        }

        $this->rows    = $rows;
        $this->opening = $opening;
        $this->closing = $balance;
        $this->period  = nice_date($from) . ' to ' . nice_date($to);
    }

    /**
     * As a document in the organisation's usual design, to print or send.
     */
    public function document(Organisation $org): Document
    {
        return (new Document([
            'type'            => 'statement',
            'number'          => 'Statement-' . $this->from . '-' . $this->to,
            'issue_date'      => Time::today()->toDateString(),
            'organisation_id' => $org->id,
            'client_id'       => $this->client->id,
            'template_id'     => $org->templateId(),
        ]))->setRelation('client', $this->client)->setRelation('organisation', $org)->setRelation('lines', [])
            ->setRelation('allocations', [])->setRelation('statement', $this);
    }

    /**
     * Everything that changed what the client owes, in the order of the days.
     *
     * @return list<object>
     */
    private function movements(): array
    {
        $rows = [];

        $invoices = model(DocumentModel::class)->where('client_id', $this->client->id)->where('type', 'invoice')
            ->where('sent_at IS NOT NULL')->where('voided_at', null)->orderBy('id')->findAll();
        \App\Entities\BaseEntity::preloadMany($invoices, 'lines', \App\Models\DocumentLineModel::class, 'document_id', 'sort_order');

        foreach ($invoices as $invoice) {
            $rows[] = self::row($invoice->issue_date, 'Invoice ' . $invoice->number, $invoice->total, 0, $invoice, null);
        }

        foreach (model(PaymentModel::class)->where('client_id', $this->client->id)->where('voided_at', null)->orderBy('id')->findAll() as $payment) {
            $reference = $payment->reference === null ? '' : ", {$payment->reference}";

            if ($payment->isRefund()) {
                $rows[] = self::row($payment->paid_on, "Given back ({$payment->method_label}{$reference})", $payment->amount, 0, null, $payment);

                continue;
            }

            $rows[] = self::row($payment->paid_on, "Payment ({$payment->method_label}{$reference})", 0, $payment->amount, null, $payment);

            if ($payment->withheld > 0) {
                $rows[] = self::row($payment->paid_on, 'Withholding tax kept back', 0, $payment->withheld, null, $payment);
            }
        }

        // On the same day the invoice comes before its payment.
        usort($rows, static fn (object $a, object $b): int => [$a->day->toDateString(), $a->payment !== null] <=> [$b->day->toDateString(), $b->payment !== null]);

        return $rows;
    }

    private static function row(Time $day, string $text, float $charged, float $paid, ?Document $document, ?object $payment): object
    {
        return (object) [
            'day' => $day, 'text' => $text, 'charged' => $charged, 'paid' => $paid, 'balance' => 0.0,
            'document' => $document, 'payment' => $payment,
        ];
    }
}
