<?php

namespace App\Controllers;

use App\Entities\Account;
use App\Entities\BaseEntity;
use App\Entities\Expense;
use App\Entities\ExpensePayment;
use App\Libraries\Period;
use App\Libraries\RepeatPeriod;
use App\Models\AccountModel;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\ExpenseCategoryModel;
use App\Models\ExpenseModel;
use App\Models\ExpensePaymentModel;
use App\Models\ProjectModel;
use App\Models\RepeatExpenseModel;
use App\Models\SupplierModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * What the business buys, and paying for it.
 */
class Expenses extends BaseController
{
    /**
     * What the account field says when the owner paid with their own money.
     */
    private const OWN_MONEY  = 'own';
    public const CURRENCIES  = ['USD', 'EUR', 'GBP', 'ZAR', 'UGX', 'TZS', 'CNY', 'INR', 'AED'];
    private const RECEIPT_KB = 10240; // 10 MB

    public function index(): string
    {
        $org      = $this->org();
        $search   = trim((string) $this->request->getGet('q'));
        $toPay    = $this->request->getGet('show') === 'to_pay';
        $category = (int) $this->request->getGet('category_id');
        $period   = Period::fromRequest();

        $matching = static function () use ($org, $search, $toPay, $category, $period): ExpenseModel {
            $model = model(ExpenseModel::class, false);

            if ($toPay) {
                $model->whereUnpaid($org->id);
            } else {
                $model->where('expenses.organisation_id', $org->id)->where('expenses.voided_at', null);

                if ($search === '') { // a search looks at all dates
                    $model->where('expenses.incurred_on >=', $period->from)->where('expenses.incurred_on <=', $period->to);
                }
            }
            if ($category > 0) {
                $model->where('expenses.category_id', $category);
            }
            if ($search !== '') {
                $model->groupStart()->like('expenses.title', $search)
                    ->orLike('expenses.reference', $search)->orLike('expenses.etims_number', $search)
                    ->orWhereIn('expenses.supplier_id', static fn ($b) => $b->select('id')->from('suppliers')
                        ->where('organisation_id', $org->id)->like('name', $search))
                    ->groupEnd();
            }

            return $model;
        };

        $sum   = $toPay ? 'expenses.amount - ' . ExpenseModel::PAID : 'expenses.amount';
        $total = $matching()->builder()->select("SUM({$sum}) AS total", false)->get()->getRow()->total;
        $model = $matching();
        $toPay ? $model->mostUrgentFirst() : $model->orderBy('expenses.incurred_on', 'DESC')->orderBy('expenses.id', 'DESC');

        $expenses = $model->paginate(30);
        BaseEntity::preload($expenses, 'supplier', SupplierModel::class, 'supplier_id');
        BaseEntity::preload($expenses, 'category', ExpenseCategoryModel::class, 'category_id');
        BaseEntity::preload($expenses, 'project', ProjectModel::class, 'project_id');
        BaseEntity::preloadMany($expenses, 'payments', ExpensePaymentModel::class, 'expense_id');

        return view('expenses/index', [
            'expenses'   => $expenses,
            'pager'      => $model->pager,
            'total'      => (float) $total,
            'toPay'      => $toPay,
            'period'     => $period,
            'search'     => $search,
            'categoryId' => $category,
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function show(int $id): string
    {
        return view('expenses/show', ['expense' => $this->findExpense($id)]);
    }

    // ── Recording and changing ─────────────────────────────────────

    /**
     * ?project_id=, ?document_id= (bought for that invoice), ?supplier_id=
     */
    public function create(): string
    {
        return $this->expenseForm();
    }

    public function store(): ResponseInterface|string
    {
        return $this->save(null);
    }

    public function edit(int $id): string
    {
        return $this->expenseForm($this->findExpense($id));
    }

    public function update(int $id): ResponseInterface|string
    {
        return $this->save($this->findExpense($id));
    }

    private function save(?Expense $expense): ResponseInterface|string
    {
        $data = $this->validExpense($expense);

        if ($data === null) {
            return $this->again(fn () => $this->expenseForm($expense));
        }

        $expenses = model(ExpenseModel::class);
        $payment  = $data['payment'];
        $repeat   = $data['repeat'] ?? null;
        unset($data['payment'], $data['repeat']);

        $db = db_connect();
        $db->transStart();
        $data['supplier_id'] = $this->supplierId($data['supplier'] ?? null, (int) $data['category_id']);
        unset($data['supplier']);

        $receipt = $this->request->getFile('receipt');
        if ($receipt?->isValid()) {
            $data['receipt_name'] = mb_substr($receipt->getClientName(), -255);
            $data['receipt_path'] = $receipt->store('receipts/' . $this->org()->id);
        }

        if ($expense === null) {
            $id = $expenses->insert($data + ['organisation_id' => $this->org()->id]);
        } else {
            $id = $expense->id;
            $expenses->update($id, $data);
        }
        if ($repeat !== null) {
            $this->repeat($expenses->find($id), $repeat);
        }
        if ($payment !== null) {
            $this->savePayment($expenses->find($id), $payment);
        }
        $db->transComplete();

        if (isset($data['receipt_path']) && $expense?->receipt_path !== null) {
            @unlink(private_path($expense->receipt_path)); // replaced
        }

        $expense = $expenses->find($id);

        return $this->saved("“{$expense->title}” saved: " . money($expense->amount) . ($expense->balance > 0 ? ', ' . money($expense->balance) . ' to pay.' : '.'), route('expenses.show', $id));
    }

    /**
     * An expense with at most one payment is edited together with it. With
     * more payments, those are changed on the expense's page.
     */
    private static function hasSimplePayment(?Expense $expense): bool
    {
        $payments = self::activePayments($expense);

        return $payments === [] || (count($payments) === 1 && $expense->balance <= 0);
    }

    /**
     * @return list<ExpensePayment>
     */
    private static function activePayments(?Expense $expense): array
    {
        return array_values(array_filter($expense?->payments ?? [], static fn (ExpensePayment $p): bool => $p->voided_at === null));
    }

    /**
     * Make the expense's only payment what the form says: null for not paid.
     *
     * @param array<string, mixed> $payment
     */
    private function savePayment(Expense $expense, array $payment): void
    {
        $payments = model(ExpensePaymentModel::class);
        $existing = self::activePayments($expense)[0] ?? null;

        if (! $payment['paid']) {
            if ($existing !== null) {
                $payments->update($existing->id, ['voided_at' => Time::now()->toDateTimeString(), 'void_reason' => 'Not paid yet']);
            }

            return;
        }

        $row = [
            'account_id' => $payment['account_id'],
            'amount'     => round($expense->amount - $payment['withheld'], 2),
            'withheld'   => $payment['withheld'],
            'fee'        => $payment['fee'],
            'reference'  => $payment['reference'],
            'paid_on'    => $payment['paid_on'],
        ];

        $existing === null
            ? $payments->insert($row + ['organisation_id' => $expense->organisation_id, 'expense_id' => $expense->id])
            : $payments->update($existing->id, $row);
    }

    /**
     * Let the expense come back every month or year, the next time one period
     * from now.
     */
    private function repeat(Expense $expense, string $period): void
    {
        $day    = ($expense->due_on ?? $expense->incurred_on)->toDateString();
        $anchor = (int) substr($day, 8, 2);

        $id = model(RepeatExpenseModel::class)->insert([
            'organisation_id'  => $expense->organisation_id,
            'supplier_id'      => $expense->supplier_id,
            'category_id'      => $expense->category_id,
            'title'            => $expense->title,
            'amount'           => $expense->amount,
            'foreign_currency' => $expense->foreign_currency,
            'foreign_amount'   => $expense->foreign_amount,
            'period'           => $period,
            'next_on'          => RepeatPeriod::next($day, $period, $anchor),
            'anchor_day'       => $anchor,
        ]);
        model(ExpenseModel::class)->update($expense->id, ['repeat_expense_id' => $id]);
    }

    // ── Paying ─────────────────────────────────────────────────────

    public function pay(int $id): string
    {
        $expense = $this->findExpense($id);

        return $this->form('expenses/_pay', [
            'title'  => 'Pay ' . ($expense->supplier->name ?? $expense->title),
            'action' => route('expenses.pay.save', $expense),
            'submit' => 'Record payment',
            'icon'   => 'cash-coin',
        ], ['expense' => $expense, 'accounts' => $this->payingAccounts(), 'account' => $this->lastAccount()]);
    }

    public function savePay(int $id): ResponseInterface|string
    {
        $expense = $this->findExpense($id);
        $foreign = $expense->foreign_amount !== null;

        $data = $this->validated([
            'account_id' => ['label' => 'Paid from', 'rules' => 'required|max_length[20]'],
            'amount'     => 'required|' . self::MONEY,
            'paid_on'    => ['label' => 'Date', 'rules' => 'required|sensible_date|not_in_future'],
            'fee'        => ['label' => 'Charges', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'withheld'   => ['label' => 'Tax kept back', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'reference'  => 'permit_empty|max_length[100]',
            'in_full'    => 'boolish',
        ]);

        if ($data !== null) {
            $data['account_id'] = $this->payingAccount($data['account_id']);
            $data['fee'] ??= 0;
            $data['withheld'] ??= 0;
            $settles = round((float) $data['amount'] + (float) $data['withheld'], 2);
            $inFull  = $foreign && filter_var($data['in_full'] ?? false, FILTER_VALIDATE_BOOL);

            if (! $inFull && $settles > $expense->balance) {
                $this->validator->setError('amount', 'That is more than the ' . money($expense->balance) . ' still to pay. Change the expense first if it cost more.');
                $data = null;
            }
        }

        if ($data === null) {
            return $this->again(fn () => $this->pay($id));
        }

        unset($data['in_full']);
        $cost = round($expense->paid + $settles, 2);
        $db   = db_connect();
        $db->transStart();
        model(ExpensePaymentModel::class)->insert($data + ['organisation_id' => $expense->organisation_id, 'expense_id' => $expense->id]);

        if ($inFull) { // what it cost in shillings is only known now
            model(ExpenseModel::class)->update($expense->id, ['amount' => $cost]);
        }
        $db->transComplete();

        return $this->saved(money($data['amount']) . " paid for “{$expense->title}”.", route('expenses.show', $expense));
    }

    public function cancelPayment(int $id): string
    {
        $payment = $this->findOwned(ExpensePaymentModel::class, $id);

        return $this->cancelForm('Cancel This Payment', route('expense-payments.cancel.save', $payment), 'The ' . money($payment->amount) . ' paid on '
            . nice_date($payment->paid_on) . ' will no longer count, and “' . $payment->expense->title . '” has to be paid again.');
    }

    public function saveCancelPayment(int $id): ResponseInterface|string
    {
        $payment = $this->findOwned(ExpensePaymentModel::class, $id);
        $reason  = $this->cancelReason();

        if ($reason === null) {
            return $this->again(fn () => $this->cancelPayment($id));
        }

        model(ExpensePaymentModel::class)->update($payment->id, ['voided_at' => Time::now()->toDateTimeString(), 'void_reason' => $reason]);

        return $this->saved('Payment cancelled.', route('expenses.show', $payment->expense_id));
    }

    // ── Cancelling ─────────────────────────────────────────────────

    public function cancel(int $id): string
    {
        $expense = $this->findExpense($id);

        return $this->cancelForm('Cancel This Expense', route('expenses.cancel.save', $expense), '“' . $expense->title . '” of ' . money($expense->amount)
            . ' will no longer count' . ($expense->paid > 0 ? ', and what was paid for it goes back to the account it came from.' : '.'));
    }

    public function saveCancel(int $id): ResponseInterface|string
    {
        $expense = $this->findExpense($id);
        $reason  = $this->cancelReason();

        if ($reason === null) {
            return $this->again(fn () => $this->cancel($id));
        }

        $cancelled = ['voided_at' => Time::now()->toDateTimeString(), 'void_reason' => $reason];
        $db        = db_connect();
        $db->transStart();
        model(ExpensePaymentModel::class)->where('expense_id', $expense->id)->where('voided_at', null)->set($cancelled)->update();
        model(ExpenseModel::class)->update($expense->id, $cancelled);
        $db->transComplete();

        return $this->saved("“{$expense->title}” cancelled.", route('expenses.show', $expense));
    }

    // ── The receipt that was photographed or uploaded ──────────────

    public function receipt(int $id): ResponseInterface
    {
        $expense = $this->findExpense($id);
        $path    = private_path((string) $expense->receipt_path);

        if ($expense->receipt_path === null || ! is_file($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->download($path, null)->setFileName($expense->receipt_name ?? basename($path));
    }

    // ── The parts ──────────────────────────────────────────────────

    /**
     * The expense's fields, and as 'payment' whether and how it was paid (null
     * when the form does not say).
     *
     * @return array<string, mixed>|null
     */
    private function validExpense(?Expense $expense): ?array
    {
        $input       = request_data();
        $payment     = null;
        $withPayment = isset($input['paid']) && self::hasSimplePayment($expense);
        $paidNow     = $withPayment && $input['paid'] === 'now';
        $comesBack   = empty($input['repeat']) ? '' : '|not_over_a_year_ago';

        $rules = [
            'title'            => ['label' => 'What it was for', 'rules' => 'required|max_length[255]'],
            'supplier'         => ['label' => 'Paid to', 'rules' => 'permit_empty|max_length[150]'],
            'category_id'      => ['label' => 'Category', 'rules' => 'required|integer'],
            'amount'           => 'required|' . self::MONEY,
            'incurred_on'      => ['label' => 'Date', 'rules' => 'required|sensible_date' . ($paidNow && empty($input['paid_on']) ? '|not_in_future' : '') . $comesBack],
            'project_id'       => ['label' => 'Project', 'rules' => 'permit_empty|integer'],
            'document_id'      => ['label' => 'Invoice', 'rules' => 'permit_empty|integer'],
            'tax_amount'       => ['label' => 'VAT', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'foreign_currency' => ['label' => 'Currency', 'rules' => 'permit_empty|in_list[' . implode(',', self::CURRENCIES) . ']'],
            'foreign_amount'   => ['label' => 'Price in that currency', 'rules' => 'permit_empty|' . self::MONEY],
            'reference'        => ['label' => 'Their invoice number', 'rules' => 'permit_empty|max_length[100]'],
            'etims_number'     => ['label' => 'eTIMS number', 'rules' => 'permit_empty|max_length[100]'],
            'notes'            => 'permit_empty|max_length[5000]',
        ];

        if ($expense === null) {
            $rules['repeat'] = ['label' => 'Comes back', 'rules' => 'permit_empty|in_list[' . implode(',', array_keys(RepeatPeriod::LABELS)) . ']'];
        }

        if ($withPayment) {
            $rules += ['paid' => 'in_list[now,later]'] + ($paidNow ? [
                'account_id'        => ['label' => 'Paid from', 'rules' => 'required|max_length[20]'],
                'fee'               => ['label' => 'Charges', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
                'withheld'          => ['label' => 'Tax kept back', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
                'payment_reference' => ['label' => 'M-Pesa code or reference', 'rules' => 'permit_empty|max_length[100]'],
                'paid_on'           => ['label' => 'Payment date', 'rules' => 'permit_empty|sensible_date|not_in_future'],
            ] : [
                'due_on'            => ['label' => 'Pay by', 'rules' => 'permit_empty|sensible_date' . $comesBack],
            ]);
        }

        if ($this->request->getFile('receipt') !== null) {
            $rules['receipt'] = ['label' => 'Receipt', 'rules' => 'max_size[receipt,' . self::RECEIPT_KB . ']|ext_in[receipt,pdf,png,jpg,jpeg,webp]'];
        }

        $data = $this->validated($rules);

        if ($data === null) {
            return null;
        }

        // ── What rules cannot say ──
        $this->findOwned(ExpenseCategoryModel::class, (int) $data['category_id']);

        if (isset($data['document_id'])) {
            $data['project_id'] ??= $this->findOwned(DocumentModel::class, (int) $data['document_id'])->project_id;
        }
        if (isset($data['project_id'])) {
            $this->findProject((int) $data['project_id']);
        }

        if (isset($data['foreign_currency']) && ! isset($data['foreign_amount'])) { // it is in shillings
            $data['foreign_currency'] = $data['foreign_amount'] = null;
        }

        if (isset($data['tax_amount']) && (float) $data['tax_amount'] >= (float) $data['amount']) {
            $this->validator->setError('tax_amount', 'The VAT is part of the amount, so it must be less.');

            return null;
        }

        if ($paidNow) {
            $payment = [
                'paid'       => true,
                'account_id' => $this->payingAccount($data['account_id']),
                'fee'        => (float) ($data['fee'] ?? 0),
                'withheld'   => (float) ($data['withheld'] ?? 0),
                'reference'  => $data['payment_reference'] ?? null,
                'paid_on'    => $data['paid_on'] ?? $data['incurred_on'],
            ];
            $data['due_on'] = null;

            if ($payment['withheld'] >= (float) $data['amount']) {
                $this->validator->setError('withheld', 'The tax kept back must be less than the amount.');

                return null;
            }
        } elseif ($withPayment) {
            $payment = ['paid' => false];
        } elseif ($expense !== null && (float) $data['amount'] < $expense->paid) {
            $this->validator->setError('amount', money($expense->paid) . ' was already paid, so it cannot be less.');

            return null;
        }

        return ['payment' => $payment] + array_diff_key($data, array_flip(['paid', 'account_id', 'fee', 'withheld', 'payment_reference', 'paid_on', 'receipt']));
    }

    private function expenseForm(?Expense $expense = null): string
    {
        $documentId = $expense?->document_id ?? ((int) $this->request->getGet('document_id') ?: null);
        $document   = $documentId === null ? null : $this->findOwned(DocumentModel::class, $documentId);
        $supplier   = (int) $this->request->getGet('supplier_id');

        return $this->form('expenses/_form', [
            'title'  => $expense === null ? 'Record an Expense' : 'Edit Expense',
            'action' => $expense === null ? route('expenses.store') : route('expenses.update', $expense),
            'method' => $expense === null ? 'POST' : 'PATCH',
            'icon'   => 'receipt',
            'files'  => true,
        ], [
            'expense'     => $expense,
            'document'    => $document,
            'projectId'   => $expense?->project_id ?? $document?->project_id ?? ((int) $this->request->getGet('project_id') ?: null),
            'supplier'    => $expense?->supplier ?? ($supplier > 0 ? $this->findOwned(SupplierModel::class, $supplier) : null),
            'suppliers'   => array_column(model(SupplierModel::class)->select('name')->where('organisation_id', $this->org()->id)->orderBy('name')->asArray()->findAll(), 'name'),
            'categories'  => $this->categoryOptions(),
            'freelancers' => $this->categoryWithCode('freelancers'),
            'projects'    => $this->projectOptions($expense?->project_id),
            'accounts'    => $this->payingAccounts(),
            'account'     => $this->lastAccount(),
            'payment'     => self::activePayments($expense)[0] ?? null,
            'withPayment' => self::hasSimplePayment($expense),
        ]);
    }

    /**
     * The supplier with this name; a new name makes a new supplier.
     */
    private function supplierId(?string $name, int $categoryId): ?int
    {
        if ($name === null) {
            return null;
        }

        $suppliers = model(SupplierModel::class);
        $supplier  = $suppliers->where('organisation_id', $this->org()->id)->where('name', $name)->first();

        return $supplier->id ?? $suppliers->insert([
            'organisation_id' => $this->org()->id,
            'name'            => $name,
            'type'            => $categoryId === $this->categoryWithCode('freelancers') ? 'freelancer' : 'supplier',
        ]);
    }

    /**
     * The accounts to pay from, and the owner's own money.
     *
     * @return array<int|string, string>
     */
    private function payingAccounts(): array
    {
        return $this->accountOptions() + [self::OWN_MONEY => 'My own money (not from the business)'];
    }

    private function payingAccount(string $choice): ?int
    {
        if ($choice === self::OWN_MONEY) {
            return null;
        }

        /** @var Account $account */
        $account = $this->findOwned(AccountModel::class, (int) $choice);

        return $account->id;
    }

    /**
     * The account that was paid from last, because the next is often the same.
     */
    private function lastAccount(): int|string|null
    {
        $accounts = $this->accountOptions();
        $last     = model(ExpensePaymentModel::class)->where('organisation_id', $this->org()->id)
            ->where('voided_at', null)->where('account_id IS NOT NULL')->orderBy('id', 'DESC')->first()?->account_id;

        return isset($accounts[$last]) ? $last : array_key_first($accounts);
    }

    private function findExpense(int $id): Expense
    {
        return $this->findOwned(ExpenseModel::class, $id);
    }

    private function categoryWithCode(string $code): ?int
    {
        return model(ExpenseCategoryModel::class)->where('organisation_id', $this->org()->id)->where('code', $code)->first()?->id;
    }

    /**
     * Projects to choose from: the ones that are going on, and $selected.
     *
     * @return array<int, string>
     */
    private function projectOptions(?int $selected): array
    {
        $projects = model(ProjectModel::class)->where('organisation_id', $this->org()->id)->groupStart()
            ->whereNotIn('status', ['cancelled'])->orWhere('id', $selected ?? 0)->groupEnd()->orderBy('title')->findAll();
        BaseEntity::preload($projects, 'client', ClientModel::class, 'client_id');
        $options = [];

        foreach ($projects as $project) {
            $options[$project->id] = "{$project->title} ({$project->client->name})";
        }

        return $options;
    }
}
