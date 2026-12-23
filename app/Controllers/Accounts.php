<?php

namespace App\Controllers;

use App\Entities\Account;
use App\Libraries\Ledger;
use App\Models\AccountModel;
use App\Models\AccountMoveModel;
use App\Models\OrganisationModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * M-Pesa, bank and cash: what is in them and what went through them. Owners
 * only.
 */
class Accounts extends BaseController
{
    private const RULES = [
        'name'   => 'required|max_length[100]',
        'type'   => 'required|in_list[mpesa,bank,cash,other]',
        'pay_to' => ['label' => 'How clients pay', 'rules' => 'permit_empty|max_length[1000]'],
    ];

    public function index(): string
    {
        $accounts = $this->ledger()->accounts(withClosed: true);

        return view('accounts/index', [
            'open'    => array_filter($accounts, static fn (Account $a): bool => $a->closed_at === null),
            'closed'  => array_filter($accounts, static fn (Account $a): bool => $a->closed_at !== null),
            'started' => $this->org()->money_since !== null,
        ]);
    }

    // ── Starting balances ──────────────────────────────────────────

    public function start(): string
    {
        return $this->form('accounts/_start', [
            'title'  => 'How much do you have now?',
            'action' => route('accounts.start.save'),
            'submit' => 'Start',
            'icon'   => 'flag',
        ], ['accounts' => $this->ledger()->accounts()]);
    }

    public function saveStart(): ResponseInterface|string
    {
        $ledger   = $this->ledger();
        $accounts = $ledger->accounts();
        $rules    = [];

        foreach ($accounts as $account) {
            $rules["now_{$account->id}"] = ['label' => $account->name, 'rules' => 'permit_empty|numeric|less_than[10000000000000]|greater_than[-10000000000000]'];
        }

        $data = $this->validated($rules);

        if ($data === null) {
            return $this->again(fn () => $this->start());
        }

        $today = Time::today()->toDateString();
        $db    = db_connect();
        $db->transStart();
        foreach ($accounts as $account) {
            $ledger->start($account, $today, (float) ($data["now_{$account->id}"] ?? 0));
        }
        model(OrganisationModel::class)->update($this->org()->id, ['money_since' => $today]);
        $db->transComplete();

        return $this->saved('Your accounts are ready. From today, record everything that goes in and out.', route('accounts.index'));
    }

    // ── One account ────────────────────────────────────────────────

    public function create(): string
    {
        return $this->accountForm();
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated(self::RULES + ['now' => ['label' => 'Balance', 'rules' => 'permit_empty|numeric|less_than[10000000000000]|greater_than[-10000000000000]']]);

        if ($data === null) {
            return $this->again(fn () => $this->accountForm());
        }

        $now = (float) ($data['now'] ?? 0);
        unset($data['now']);
        $today = Time::today()->toDateString();
        $id    = model(AccountModel::class)->insert($data + ['organisation_id' => $this->org()->id, 'opened_on' => $today]);
        $this->ledger()->start($this->findAccount($id), $today, $now);

        return $this->saved("{$data['name']} added.", route('accounts.index'));
    }

    public function show(int $id): string
    {
        $account = $this->findAccount($id);
        $month   = (string) $this->request->getGet('month');
        $month   = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : Time::today()->format('Y-m');
        $first   = Time::parse("{$month}-01");

        return view('accounts/show', [
            'account'  => $account,
            'month'    => $first,
            'previous' => $first->subMonths(1)->format('Y-m'),
            'next'     => $first->addMonths(1)->format('Y-m'),
            'entries'  => $this->ledger()->history($account, $first->toDateString(), $first->format('Y-m-t')),
        ]);
    }

    public function edit(int $id): string
    {
        return $this->accountForm($this->findAccount($id));
    }

    public function update(int $id): ResponseInterface|string
    {
        $account = $this->findAccount($id);
        $data    = $this->validated(self::RULES + [
            'opening_balance' => ['label' => 'Starting balance', 'rules' => 'required|numeric|less_than[10000000000000]|greater_than[-10000000000000]'],
        ]);

        if ($data === null) {
            return $this->again(fn () => $this->accountForm($account));
        }

        model(AccountModel::class)->update($account->id, $data);

        return $this->saved("{$data['name']} saved.", route('accounts.show', $account));
    }

    /**
     * Stop using an account, or use it again. What went through it stays.
     */
    public function toggle(int $id): ResponseInterface
    {
        $account = $this->findAccount($id);

        if ($account->closed_at === null && $account->balance != 0) {
            return $this->goBack('Its balance must be 0 first. Move the ' . money($account->balance) . ' to another account.', 'error');
        }

        $closing = $account->closed_at === null;
        model(AccountModel::class)->update($account->id, ['closed_at' => $closing ? Time::now()->toDateTimeString() : null]);

        return redirect()->to(route('accounts.index'))->with('success', $account->name . ($closing ? ' is no longer used.' : ' is in use again.'));
    }

    // ── Checking the balance ───────────────────────────────────────

    public function check(int $id): string
    {
        $account = $this->findAccount($id);

        return $this->form('accounts/_check', [
            'title'  => "Check {$account->name}",
            'action' => route('accounts.check.save', $account),
            'submit' => 'Save',
            'icon'   => 'check2-square',
        ], ['account' => $account]);
    }

    /**
     * Compare with the real balance. A difference becomes a correction.
     */
    public function saveCheck(int $id): ResponseInterface|string
    {
        $account = $this->findAccount($id);
        $data    = $this->validated([
            'real' => ['label' => 'Real balance', 'rules' => 'required|numeric|less_than[10000000000000]|greater_than[-10000000000000]'],
            'note' => 'permit_empty|max_length[255]',
        ]);

        if ($data === null) {
            return $this->again(fn () => $this->check($id));
        }

        $difference = round((float) $data['real'] - $account->balance, 2);

        if ($difference != 0) {
            model(AccountMoveModel::class)->insert([
                'organisation_id' => $account->organisation_id,
                'type'            => 'correction',
                'from_account_id' => $difference < 0 ? $account->id : null,
                'to_account_id'   => $difference > 0 ? $account->id : null,
                'amount'          => abs($difference),
                'moved_on'        => Time::today()->toDateString(),
                'description'     => $data['note'] ?? 'Found when checking the balance',
            ]);
        }
        model(AccountModel::class)->update($account->id, ['checked_on' => Time::today()->toDateString()]);

        return $this->saved($difference == 0
            ? "{$account->name} is right."
            : "{$account->name} corrected by " . money($difference) . '.', route('accounts.show', $account));
    }

    private function accountForm(?Account $account = null): string
    {
        return $this->form('accounts/_form', [
            'title'  => $account === null ? 'New Account' : "Edit {$account->name}",
            'action' => $account === null ? route('accounts.store') : route('accounts.update', $account),
            'method' => $account === null ? 'POST' : 'PATCH',
            'icon'   => 'wallet2',
        ], ['account' => $account]);
    }

    private function findAccount(int $id): Account
    {
        return $this->findOwned(AccountModel::class, $id);
    }

    private function ledger(): Ledger
    {
        return new Ledger($this->org()->id);
    }
}
