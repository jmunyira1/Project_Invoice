<?php

namespace App\Libraries;

use App\Entities\Document;
use App\Entities\Payment;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentAllocationModel;
use App\Models\PaymentModel;
use Closure;
use CodeIgniter\I18n\Time;

/**
 * Which payments pay for which invoices.
 *
 * An invoice is paid by allocations: parts of payments. What a payment has
 * left over is the client's credit, for the next invoice. Only this class
 * changes allocations, so balances, reports and statements always agree.
 *
 * Money received for a project is only used for that project's invoices. Money
 * received without a project can pay any of the client's invoices.
 */
class Settlement
{
    /**
     * Record money from a client. It pays the given invoice first, and then
     * the client's other unpaid invoices, the longest due first.
     *
     * @param array<string, mixed> $data the payment's fields
     */
    public function receive(array $data, ?Document $invoice = null): Payment
    {
        return $this->locked((int) $data['client_id'], function () use ($data, $invoice): Payment {
            $payments = model(PaymentModel::class);
            $id       = $payments->insert($data + ['project_id' => $invoice?->project_id, 'kind' => 'part_payment']);

            $this->spread($payments->find($id), $invoice);
            $payments->update($id, ['kind' => $this->kindOf($payments->find($id))]);
            $payment = $payments->find($id);
            $this->syncInstallments($payment->client_id);

            return $payment;
        });
    }

    /**
     * Give (part of) a payment back to the client. It is taken from what is
     * left of the payment first, and then from the invoices it paid, which are
     * then owed again.
     *
     * @param array<string, mixed> $data amount, account_id, method, paid_on ...
     */
    public function refund(Payment $payment, array $data): Payment
    {
        return $this->locked($payment->client_id, function () use ($payment, $data): Payment {
            $payments = model(PaymentModel::class);
            $refund   = $payments->find($payments->insert($data + [
                'organisation_id' => $payment->organisation_id,
                'client_id'       => $payment->client_id,
                'project_id'      => $payment->project_id,
                'installment_id'  => $payment->installment_id,
                'refund_of'       => $payment->id,
                'kind'            => 'refund',
            ]));

            // Below zero: more was given back than was left of the payment.
            $short       = -$this->unused($payment->id);
            $allocations = model(PaymentAllocationModel::class);
            foreach ($allocations->where('payment_id', $payment->id)->orderBy('id', 'DESC')->findAll() as $allocation) {
                if ($short <= 0) {
                    break;
                }
                $part  = min($short, $allocation->amount);
                $short = round($short - $part, 2);
                $this->setAllocation($allocation->id, $allocation->amount - $part);
            }
            $this->syncInstallments($payment->client_id);

            return $refund;
        });
    }

    /**
     * Cancel a payment that was a mistake: what it paid is owed again. Its
     * receipt is cancelled too.
     */
    public function cancelPayment(Payment $payment, string $reason): void
    {
        $this->locked($payment->client_id, function () use ($payment, $reason): void {
            $cancelled = ['voided_at' => Time::now()->toDateTimeString(), 'void_reason' => $reason];

            model(PaymentAllocationModel::class)->where('payment_id', $payment->id)->delete();
            model(PaymentModel::class)->update($payment->id, $cancelled);
            model(DocumentModel::class)->where('payment_id', $payment->id)->where('voided_at', null)->set($cancelled)->update();

            if ($payment->refund_of !== null) { // the client did keep having paid
                $this->spread(model(PaymentModel::class)->find($payment->refund_of));
            }
            $this->syncInstallments($payment->client_id);
        });
    }

    /**
     * Cancel an invoice or another document. What was paid for it becomes the
     * client's credit.
     */
    public function cancelDocument(Document $document, string $reason): void
    {
        $this->locked($document->client_id, function () use ($document, $reason): void {
            model(PaymentAllocationModel::class)->where('document_id', $document->id)->delete();
            model(InstallmentModel::class)->where('document_id', $document->id)->set('document_id', null)->update();
            model(DocumentModel::class)->update($document->id, [
                'voided_at'   => Time::now()->toDateTimeString(),
                'void_reason' => $reason,
            ]);
            $this->syncInstallments($document->client_id);
        });
    }

    /**
     * Use the client's credit for an invoice. Returns how much was used.
     *
     * @param bool $anyProject also use money received for other projects
     */
    public function useCredit(Document $invoice, bool $anyProject = false): float
    {
        return $this->locked($invoice->client_id, function () use ($invoice, $anyProject): float {
            $credits   = $this->credits($invoice, $anyProject);
            $available = array_sum(array_map(static fn (Payment $p): float => $p->unused, $credits));
            $used      = 0.0;

            foreach ($credits as $payment) {
                $part = min($payment->unused, round($available - $used, 2));
                $used += $this->allocate($payment->id, $invoice->id, $part);
            }
            $this->syncInstallments($invoice->client_id);

            return round($used, 2);
        });
    }

    /**
     * The credit that could be used for an invoice.
     */
    public function creditFor(Document $invoice, bool $anyProject = false): float
    {
        return max(0.0, round(array_sum(array_map(static fn (Payment $p): float => $p->unused, $this->credits($invoice, $anyProject))), 2));
    }

    /**
     * What clients have paid that no invoice has used, by client id.
     *
     * @return array<int, float>
     */
    public static function creditByClient(int $organisationId, ?int $clientId = null): array
    {
        $payments = model(PaymentModel::class)->builder()
            ->select('client_id, SUM(' . PaymentModel::UNUSED . ') AS credit', false)
            ->where('organisation_id', $organisationId)->where('voided_at', null)->groupBy('client_id');

        if ($clientId !== null) {
            $payments->where('client_id', $clientId);
        }

        $credit = array_column($payments->get()->getResultArray(), 'credit', 'client_id');

        return array_filter(array_map(static fn ($amount): float => round((float) $amount, 2), $credit));
    }

    // ── The parts ──────────────────────────────────────────────────

    /**
     * Use what is left of a payment for unpaid invoices: the given one first.
     */
    private function spread(Payment $payment, ?Document $first = null): void
    {
        $unpaid = model(DocumentModel::class)->unpaid($payment->organisation_id)->where('documents.client_id', $payment->client_id);

        if ($payment->project_id !== null) {
            $unpaid->where('documents.project_id', $payment->project_id);
        }

        $ids = array_map(static fn (Document $d): int => $d->id, $unpaid->findAll());

        foreach (array_unique([...($first === null ? [] : [$first->id]), ...$ids]) as $id) {
            $this->allocate($payment->id, $id, $this->unused($payment->id));
        }
    }

    /**
     * Let a payment pay (more of) an invoice: at most $amount, and at most
     * what the invoice still needs. Returns how much it became.
     */
    private function allocate(int $paymentId, int $invoiceId, float $amount): float
    {
        $invoice = model(DocumentModel::class)->find($invoiceId);
        $part    = round(min($amount, $invoice->total - $this->paid($invoiceId)), 2);

        if ($part <= 0) {
            return 0.0;
        }

        $allocations = model(PaymentAllocationModel::class);
        $existing    = $allocations->where('payment_id', $paymentId)->where('document_id', $invoiceId)->first();

        $existing === null
            ? $allocations->insert(['payment_id' => $paymentId, 'document_id' => $invoiceId, 'amount' => $part])
            : $this->setAllocation($existing->id, $existing->amount + $part);

        return $part;
    }

    private function setAllocation(int $id, float $amount): void
    {
        $amount = round($amount, 2);

        $amount > 0
            ? model(PaymentAllocationModel::class)->update($id, ['amount' => $amount])
            : model(PaymentAllocationModel::class)->delete($id);
    }

    private function paid(int $invoiceId): float
    {
        $row = model(PaymentAllocationModel::class)->selectSum('amount')->where('document_id', $invoiceId)->asArray()->first();

        return round((float) ($row['amount'] ?? 0), 2);
    }

    /**
     * What is left of a payment. Below zero if too much was given back.
     */
    private function unused(int $paymentId): float
    {
        return (float) model(PaymentModel::class)->withUnused()->where('payments.id', $paymentId)->first()?->unused;
    }

    /**
     * The payments with something left that an invoice may use, oldest first.
     * Old refunds that belong to no payment come along as a minus.
     *
     * @return list<Payment>
     */
    private function credits(Document $invoice, bool $anyProject): array
    {
        $payments = model(PaymentModel::class)->withUnused()
            ->where('payments.client_id', $invoice->client_id)->orderBy('paid_on')->orderBy('id');

        if (! $anyProject) {
            $payments->groupStart()->where('project_id', null);
            if ($invoice->project_id !== null) {
                $payments->orWhere('project_id', $invoice->project_id);
            }
            $payments->groupEnd();
        }

        return array_values(array_filter($payments->findAll(), static fn (Payment $p): bool => $p->unused != 0));
    }

    /**
     * What to call a payment on its receipt.
     */
    private function kindOf(Payment $payment): string
    {
        $first = $payment->allocations[0] ?? null; // the invoice it was for

        return match (true) {
            $payment->installment_id !== null                         => 'installment',
            $first === null                                           => 'deposit',
            $first->document->balance > 0                             => 'part_payment',
            $first->document->total_paid - $first->amount > 0         => 'balance',
            default                                                   => 'full',
        };
    }

    /**
     * Keep the stored status of a client's installments up to date.
     */
    private function syncInstallments(int $clientId): void
    {
        $installments = model(InstallmentModel::class)->select('installments.*')
            ->join('projects', 'projects.id = installments.project_id')
            ->where('projects.client_id', $clientId)->findAll();

        foreach ($installments as $installment) {
            $installment->syncStatus();
        }
    }

    /**
     * Do this in one go, and one at a time for each client: two payments
     * recorded at the same moment must not pay the same invoice twice.
     */
    private function locked(int $clientId, Closure $work): mixed
    {
        $db = db_connect();
        $db->transStart();
        $db->query('SELECT id FROM clients WHERE id = ? FOR UPDATE', [$clientId]);
        $result = $work();
        $db->transComplete();

        return $result;
    }
}
