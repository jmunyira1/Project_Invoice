<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Client;
use App\Entities\Document;
use App\Entities\Installment;
use App\Entities\Payment;
use App\Entities\Project;
use App\Libraries\DocumentWriter;
use App\Libraries\Period;
use App\Libraries\Settlement;
use App\Models\AccountModel;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Money received from clients, and given back. App\Libraries\Settlement works
 * out which invoices it pays.
 */
class Payments extends BaseController
{
    public function index(): string
    {
        $org      = $this->org();
        $search   = trim((string) $this->request->getGet('q'));
        $period   = Period::fromRequest();
        $matching = static function () use ($org, $search, $period): PaymentModel {
            $model = model(PaymentModel::class, false);
            $model->where('payments.organisation_id', $org->id);

            if ($search === '') {
                return $model->where('payments.voided_at', null)
                    ->where('payments.paid_on >=', $period->from)->where('payments.paid_on <=', $period->to);
            }

            return $model->groupStart()->like('payments.reference', $search)->orLike('payments.certificate', $search)
                ->orWhereIn('payments.client_id', static fn ($b) => $b->select('id')->from('clients')
                    ->where('organisation_id', $org->id)->like('name', $search))
                ->groupEnd();
        };

        $total = $matching()->builder()->select("SUM(IF(kind = 'refund', -amount, amount)) AS total", false)
            ->where('payments.voided_at', null)->get()->getRow()->total;

        $model    = $matching();
        $payments = $model->withInvoiceNumbers()->orderBy('payments.paid_on', 'DESC')->orderBy('payments.id', 'DESC')->paginate(30);
        BaseEntity::preload($payments, 'client', ClientModel::class, 'client_id');
        BaseEntity::preload($payments, 'project', ProjectModel::class, 'project_id');
        BaseEntity::preload($payments, 'account', AccountModel::class, 'account_id');

        return view('payments/index', [
            'payments' => $payments,
            'pager'    => $model->pager,
            'total'    => (float) $total,
            'period'   => $period,
            'search'   => $search,
        ]);
    }

    public function show(int $id): string
    {
        return view('payments/show', ['payment' => $this->findPayment($id)]);
    }

    // ── Recording ──────────────────────────────────────────────────

    /**
     * ?document_id=, ?installment_id=, ?project_id= or ?client_id= says what
     * the payment is for, as far as that is known.
     */
    public function create(): string
    {
        return $this->paymentForm();
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated([
            'client_id'        => ['label' => 'Client', 'rules' => 'required|integer'],
            'project_id'       => ['label' => 'Project', 'rules' => 'permit_empty|integer'],
            'document_id'      => ['label' => 'Invoice', 'rules' => 'permit_empty|integer'],
            'installment_id'   => ['label' => 'Installment', 'rules' => 'permit_empty|integer'],
            'amount'           => 'required|' . self::MONEY,
            'withheld'         => ['label' => 'Tax kept back', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'certificate'      => ['label' => 'Certificate number', 'rules' => 'permit_empty|max_length[100]'],
            'generate_receipt' => 'boolish',
        ] + self::detailRules());

        if ($data === null) {
            return $this->again(fn () => $this->paymentForm());
        }

        $for = $this->whatFor();

        if ($for['client']?->id !== (int) $data['client_id']) {
            $this->validator->setError('client_id', 'That invoice or project is another client’s.');

            return $this->again(fn () => $this->paymentForm());
        }

        $this->findOwned(AccountModel::class, (int) $data['account_id']);
        $withReceipt = filter_var($data['generate_receipt'] ?? false, FILTER_VALIDATE_BOOL);
        unset($data['generate_receipt'], $data['document_id']);

        $invoice = $for['invoice'];
        $writer  = new DocumentWriter($this->org());
        $db      = db_connect();
        $db->transStart();

        if ($invoice?->is_draft) { // they are paying it, so they have it
            $writer->send($invoice);
        }

        $payment = (new Settlement())->receive([
            'organisation_id' => $this->org()->id,
            'project_id'      => $invoice === null ? $for['project']?->id : $invoice->project_id,
            'installment_id'  => $for['installment']?->id,
            'withheld'        => (float) ($data['withheld'] ?? 0),
        ] + $data, $invoice);
        $receipt = $withReceipt ? $writer->receipt($payment) : null;
        $db->transComplete();

        $message = money($payment->amount) . " from {$for['client']->name} recorded.";

        return $receipt === null
            ? $this->saved($message, route('payments.show', $payment))
            : $this->goTo(route('documents.show', $receipt), "{$message} Receipt {$receipt->number} made.");
    }

    /**
     * Change how it was paid. The amount cannot be changed: cancel the payment
     * and record it again.
     */
    public function edit(int $id): string
    {
        $payment = $this->findPayment($id);

        return $this->form('payments/_details_form', [
            'title'  => 'Edit Payment',
            'action' => route('payments.update', $payment),
            'method' => 'PATCH',
        ], ['payment' => $payment, 'accounts' => $this->accountOptions(), 'methods' => $this->methodsByAccount()]);
    }

    public function update(int $id): ResponseInterface|string
    {
        $payment = $this->findPayment($id);
        $data    = $this->validated(['certificate' => ['label' => 'Certificate number', 'rules' => 'permit_empty|max_length[100]']] + self::detailRules());

        if ($data === null) {
            return $this->again(fn () => $this->edit($id));
        }

        $this->findOwned(AccountModel::class, (int) $data['account_id']);
        model(PaymentModel::class)->update($payment->id, $data);

        return $this->saved('Payment saved.', route('payments.show', $payment));
    }

    // ── Giving back, and cancelling ────────────────────────────────

    public function refund(int $id): string
    {
        $payment = $this->findPayment($id);

        return $this->form('payments/_refund_form', [
            'title'  => "Give Money Back to {$payment->client->name}",
            'action' => route('payments.refund.save', $payment),
            'submit' => 'Record refund',
            'icon'   => 'arrow-return-left',
        ], ['payment' => $payment, 'accounts' => $this->accountOptions(), 'methods' => $this->methodsByAccount()]);
    }

    public function saveRefund(int $id): ResponseInterface|string
    {
        $payment = $this->findPayment($id);
        $data    = $this->validated(['amount' => 'required|' . self::MONEY] + self::detailRules());
        $left    = round($payment->amount - $payment->refunded, 2);

        if ($data !== null && ($payment->isRefund() || $payment->voided_at !== null || (float) $data['amount'] > $left)) {
            $this->validator->setError('amount', 'At most ' . money(max(0, $left)) . ' of this payment can be given back.');
            $data = null;
        }

        if ($data === null) {
            return $this->again(fn () => $this->refund($id));
        }

        $this->findOwned(AccountModel::class, (int) $data['account_id']);
        (new Settlement())->refund($payment, $data);

        return $this->saved(money($data['amount']) . " given back to {$payment->client->name}.", route('payments.show', $payment));
    }

    public function cancel(int $id): string
    {
        $payment = $this->findPayment($id);

        return $this->cancelForm($payment->isRefund() ? 'Cancel This Refund' : 'Cancel This Payment', route('payments.cancel.save', $payment), 'The '
            . money($payment->amount) . ($payment->isRefund() ? ' given back to ' : ' from ') . $payment->client->name . ' on ' . nice_date($payment->paid_on)
            . ' will no longer count.' . ($payment->isRefund() ? '' : ' What it paid is owed again, and its receipt is cancelled too.')
            . ' Only do this if it was recorded by mistake.');
    }

    public function saveCancel(int $id): ResponseInterface|string
    {
        $payment = $this->findPayment($id);
        $reason  = $this->cancelReason();

        if ($reason !== null && $payment->refunded > 0) {
            $this->validator->setError('reason', 'Part of it was given back. Cancel that refund first.');
            $reason = null;
        }

        if ($reason === null) {
            return $this->again(fn () => $this->cancel($id));
        }

        if ($payment->voided_at === null) {
            (new Settlement())->cancelPayment($payment, $reason);
        }

        return $this->saved($payment->isRefund() ? 'Refund cancelled.' : 'Payment cancelled.', route('payments.show', $payment));
    }

    /**
     * Open the payment's receipt. It is made if there is none yet.
     */
    public function receipt(int $id): ResponseInterface
    {
        $payment = $this->findPayment($id);

        if ($payment->isRefund() || $payment->voided_at !== null) {
            return $this->goBack('There is no receipt for a refund or a cancelled payment.', 'error');
        }

        return redirect()->to(route('documents.show', $payment->receipt ?? (new DocumentWriter($this->org()))->receipt($payment)));
    }

    // ── The parts ──────────────────────────────────────────────────

    /**
     * How money came in or went out.
     *
     * @return array<string, array<string, string>|string>
     */
    private static function detailRules(): array
    {
        return [
            'account_id' => ['label' => 'Account', 'rules' => 'required|integer'],
            'method'     => ['label' => 'How', 'rules' => 'required|in_list[' . implode(',', array_keys(Payment::METHODS)) . ']'],
            'reference'  => 'permit_empty|max_length[100]',
            'paid_on'    => ['label' => 'Date', 'rules' => 'required|sensible_date|not_in_future'],
            'notes'      => 'permit_empty|max_length[5000]',
        ];
    }

    /**
     * What the payment is for, from the form or the link that opened it. An
     * invoice, installment or project also says who the client is.
     *
     * @return array{client: Client|null, project: Project|null, invoice: Document|null, installment: Installment|null}
     */
    private function whatFor(): array
    {
        $input = request_data();
        $id    = fn (string $field): int => (int) ($input[$field] ?? $this->request->getGet($field) ?? 0);

        $installment = $id('installment_id') > 0 ? $this->findOwned(InstallmentModel::class, $id('installment_id')) : null;
        $invoice     = $id('document_id') > 0 ? $this->findOwned(DocumentModel::class, $id('document_id')) : $installment?->document;

        if ($invoice !== null && ($invoice->type !== 'invoice' || $invoice->voided_at !== null)) {
            $invoice = null; // only invoices are paid
        }

        $projectId = $installment->project_id ?? $invoice->project_id ?? ($id('project_id') ?: null);
        $project   = $projectId === null ? null : $this->findProject($projectId);
        $clientId  = $invoice->client_id ?? $project->client_id ?? ($id('client_id') ?: null);

        return [
            'client'      => $clientId === null ? null : $this->findOwned(ClientModel::class, $clientId),
            'project'     => $project,
            'invoice'     => $invoice,
            'installment' => $installment,
        ];
    }

    private function paymentForm(): string
    {
        $for      = $this->whatFor();
        $client   = $for['client'];
        $invoices = [];

        if ($client !== null) {
            // Unpaid ones, and drafts: paying a draft also marks it as sent.
            $invoices = model(DocumentModel::class)->unpaid($this->org()->id)->where('documents.client_id', $client->id)->findAll();
            array_push($invoices, ...model(DocumentModel::class)->where('client_id', $client->id)->where('type', 'invoice')
                ->where('sent_at', null)->where('voided_at', null)->orderBy('id')->findAll());
        }

        $settlement = new Settlement();
        $balances   = [];

        foreach ($invoices as $invoice) { // what is left when the client's credit is used
            $credit                 = $invoice->is_draft ? $settlement->creditFor($invoice) : 0.0;
            $balances[$invoice->id] = max(0.0, round($invoice->balance - $credit, 2));
        }

        $amount = match (true) {
            $for['invoice'] !== null     => $balances[$for['invoice']->id] ?? null,
            $for['installment'] !== null => max(0.0, $for['installment']->balance),
            default                      => null,
        };

        $accounts = $this->accountOptions();
        $last     = model(PaymentModel::class)->where('organisation_id', $this->org()->id)->where('account_id IS NOT NULL')
            ->where('voided_at', null)->orderBy('id', 'DESC')->first()?->account_id;

        return $this->form('payments/_form', [
            'title'  => 'Record a Payment',
            'action' => route('payments.store'),
            'submit' => 'Save payment',
            'icon'   => 'cash-coin',
        ], $for + [
            'clients'  => $client === null || $for['invoice'] === null && $for['project'] === null
                ? array_column(model(ClientModel::class)->select('id, name')->where('organisation_id', $this->org()->id)->orderBy('name')->asArray()->findAll(), 'name', 'id')
                : [],
            'projects' => $client === null ? [] : array_column(model(ProjectModel::class)->select('id, title')->where('client_id', $client->id)
                ->where('status !=', 'cancelled')->orderBy('title')->asArray()->findAll(), 'title', 'id'),
            'invoices' => $invoices,
            'balances' => $balances,
            'amount'   => $amount,
            'accounts' => $accounts,
            'account'  => isset($accounts[$last]) ? $last : array_key_first($accounts),
            'methods'  => $this->methodsByAccount(),
        ]);
    }

    /**
     * How money usually gets into each account.
     *
     * @return array<int, string>
     */
    private function methodsByAccount(): array
    {
        $methods = [];

        foreach (model(AccountModel::class)->where('organisation_id', $this->org()->id)->findAll() as $account) {
            $methods[$account->id] = $account->method;
        }

        return $methods;
    }

    private function findPayment(int $id): Payment
    {
        return $this->findOwned(PaymentModel::class, $id);
    }
}
