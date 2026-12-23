<?php

namespace App\Libraries;

use App\Entities\Account;
use App\Entities\AccountMove;
use App\Models\AccountModel;
use DateTimeImmutable;

/**
 * What went into and out of an organisation's accounts. Every balance comes
 * from here: the starting balance plus the entries since that day.
 *
 * An entry before an account's first day (opened_on) is not counted, because
 * the starting balance already includes it.
 */
class Ledger
{
    public function __construct(private readonly int $organisationId)
    {
    }

    /**
     * The balance of each account now, or at the end of a day. An account that
     * did not exist yet on that day is left out.
     *
     * @return array<int, float> by account id
     */
    public function balances(?string $on = null): array
    {
        $rows = db_connect()->query(
            "SELECT a.id, a.opening_balance + COALESCE(SUM(e.amount), 0) AS balance
             FROM accounts a
             LEFT JOIN ({$this->entries()}) e ON e.account_id = a.id AND e.day >= a.opened_on" . ($on === null ? '' : ' AND e.day <= ?') . '
             WHERE a.organisation_id = ?' . ($on === null ? '' : ' AND a.opened_on <= ?') . '
             GROUP BY a.id, a.opening_balance',
            $on === null ? [$this->organisationId] : [$on, $this->organisationId, $on],
        )->getResultArray();

        return array_map(static fn ($balance): float => round((float) $balance, 2), array_column($rows, 'balance', 'id'));
    }

    /**
     * The accounts in use (or all), each with its balance.
     *
     * @return list<Account>
     */
    public function accounts(bool $withClosed = false): array
    {
        $accounts = model(AccountModel::class)->where('organisation_id', $this->organisationId);

        if (! $withClosed) {
            $accounts->where('closed_at', null);
        }

        $accounts = $accounts->orderBy('closed_at IS NOT NULL, id', '', false)->findAll();
        $balances = $this->balances();

        foreach ($accounts as $account) {
            $account->setRelation('balance', $balances[$account->id] ?? 0.0);
        }

        return $accounts;
    }

    /**
     * Start an account: say what is in it now. What was recorded since that
     * day is taken into account, so that the balance is right from now on.
     */
    public function start(Account $account, string $day, float $balanceNow): void
    {
        $accounts = model(AccountModel::class);
        $accounts->update($account->id, ['opened_on' => $day, 'opening_balance' => 0]);
        $since = $this->balances()[$account->id] ?? 0.0;
        $accounts->update($account->id, ['opening_balance' => round($balanceNow - $since, 2)]);
    }

    /**
     * An account's entries in a period, the latest first, each with the
     * balance after it.
     *
     * @return list<object>
     */
    public function history(Account $account, string $from, string $to): array
    {
        $rows = db_connect()->query(
            "SELECT * FROM ({$this->entries()}) e WHERE e.account_id = ? AND e.day >= ? AND e.day <= ? ORDER BY e.day, e.created_at, e.source_id, e.kind = 'fee'",
            [$account->id, max($from, $account->opened_on->toDateString()), $to],
        )->getResult();

        $dayBefore = (new DateTimeImmutable($from . ' -1 day'))->format('Y-m-d');
        $balance   = $this->balances($dayBefore)[$account->id] ?? $account->opening_balance;

        foreach ($rows as $row) {
            $row->amount  = (float) $row->amount;
            $balance      = round($balance + $row->amount, 2);
            $row->balance = $balance;
            $row->label   = self::label($row->kind);
        }

        return array_reverse($rows);
    }

    /**
     * How much went in and out in a period, for each account and kind of entry.
     *
     * @return list<object{account_id: int, kind: string, in: float, out: float}>
     */
    public function flows(string $from, string $to): array
    {
        $rows = db_connect()->query(
            "SELECT e.account_id, e.kind, SUM(GREATEST(e.amount, 0)) AS money_in, SUM(GREATEST(-e.amount, 0)) AS money_out
             FROM ({$this->entries()}) e JOIN accounts a ON a.id = e.account_id AND e.day >= a.opened_on
             WHERE e.day >= ? AND e.day <= ? GROUP BY e.account_id, e.kind",
            [$from, $to],
        )->getResult();

        return array_map(static fn (object $row): object => (object) [
            'account_id' => (int) $row->account_id, 'kind' => $row->kind,
            'in'         => round((float) $row->money_in, 2), 'out' => round((float) $row->money_out, 2),
        ], $rows);
    }

    /**
     * The kinds of entries, in words.
     */
    public static function label(string $kind): string
    {
        return match ($kind) {
            'client'  => 'Payment from client',
            'refund'  => 'Refund to client',
            'expense' => 'Expense',
            'fee'     => 'Transaction charges',
            default   => AccountMove::label($kind),
        };
    }

    /**
     * Every entry of every account, as a query. Money out is negative.
     */
    private function entries(): string
    {
        $id = $this->organisationId;

        return <<<SQL
            SELECT p.account_id, p.paid_on AS day, p.created_at, IF(p.kind = 'refund', -p.amount, p.amount) AS amount,
                   IF(p.kind = 'refund', 'refund', 'client') AS kind, 'payment' AS source, p.id AS source_id,
                   c.name AS party, p.reference, p.notes AS details
            FROM payments p JOIN clients c ON c.id = p.client_id
            WHERE p.organisation_id = {$id} AND p.voided_at IS NULL AND p.account_id IS NOT NULL
            UNION ALL
            SELECT y.account_id, y.paid_on, y.created_at, -y.amount, 'expense', 'expense', e.id, s.name, y.reference, e.title
            FROM expense_payments y JOIN expenses e ON e.id = y.expense_id LEFT JOIN suppliers s ON s.id = e.supplier_id
            WHERE y.organisation_id = {$id} AND y.voided_at IS NULL AND y.account_id IS NOT NULL AND y.amount > 0
            UNION ALL
            SELECT y.account_id, y.paid_on, y.created_at, -y.fee, 'fee', 'expense', e.id, NULL, y.reference, e.title
            FROM expense_payments y JOIN expenses e ON e.id = y.expense_id
            WHERE y.organisation_id = {$id} AND y.voided_at IS NULL AND y.account_id IS NOT NULL AND y.fee > 0
            UNION ALL
            SELECT m.from_account_id, m.moved_on, m.created_at, -m.amount, m.type, 'move', m.id, CONCAT('To ', a.name), m.reference, m.description
            FROM account_moves m LEFT JOIN accounts a ON a.id = m.to_account_id
            WHERE m.organisation_id = {$id} AND m.voided_at IS NULL AND m.from_account_id IS NOT NULL
            UNION ALL
            SELECT m.from_account_id, m.moved_on, m.created_at, -m.fee, 'fee', 'move', m.id, CONCAT('To ', a.name), m.reference, m.description
            FROM account_moves m LEFT JOIN accounts a ON a.id = m.to_account_id
            WHERE m.organisation_id = {$id} AND m.voided_at IS NULL AND m.from_account_id IS NOT NULL AND m.fee > 0
            UNION ALL
            SELECT m.to_account_id, m.moved_on, m.created_at, m.amount, m.type, 'move', m.id, CONCAT('From ', a.name), m.reference, m.description
            FROM account_moves m LEFT JOIN accounts a ON a.id = m.from_account_id
            WHERE m.organisation_id = {$id} AND m.voided_at IS NULL AND m.to_account_id IS NOT NULL
            SQL;
    }
}
