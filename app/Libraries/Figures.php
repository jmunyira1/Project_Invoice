<?php

namespace App\Libraries;

use App\Entities\Organisation;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;
use CodeIgniter\I18n\Time;
use DateTimeImmutable;

/**
 * The figures behind the dashboard and the reports. What was cancelled never
 * counts.
 *
 * Profit can be worked out in two ways:
 * - by money: income counts when the client pays, an expense when it is paid;
 * - by invoices: income counts on the date of the invoice, and an expense on
 *   the date it was made, paid or not.
 */
class Figures
{
    public const BY = [
        'money'    => 'What was really received and paid',
        'invoices' => 'Invoices sent and bills received, paid or not',
    ];

    /**
     * How late something is: [label, from day, to day]. Without a due date
     * nothing is late, as everywhere in the app.
     */
    private const AGES = [
        ['Not late', PHP_INT_MIN, 0],
        ['1–30 days late', 1, 30],
        ['31–60', 31, 60],
        ['61–90', 61, 90],
        ['Over 90', 91, PHP_INT_MAX],
    ];

    private const LINE_TAX = 'ROUND(l.total_price * l.tax_rate / 100, 2)';

    public function __construct(private readonly Organisation $org)
    {
    }

    // ── Profit ─────────────────────────────────────────────────────

    /**
     * Income and expenses in a period, the largest first.
     *
     * @param string $by one of BY
     *
     * @return array{income: array<string, float>, direct: array<string, float>, running: array<string, float>}
     */
    public function result(string $from, string $to, string $by = 'money'): array
    {
        $result = ['income' => [], 'direct' => [], 'running' => []];

        foreach ($this->entries($from, $to, $by) as $entry) {
            $result[$entry->part][$entry->name] = round(($result[$entry->part][$entry->name] ?? 0.0) + (float) $entry->amount, 2);
        }

        foreach ($result as &$part) {
            $part = array_filter($part, static fn (float $amount): bool => $amount != 0);
            arsort($part);
        }

        return $result;
    }

    public function profit(string $from, string $to, string $by = 'money'): float
    {
        return self::profitOf($this->result($from, $to, $by));
    }

    /**
     * @param array{income: array<string, float>, direct: array<string, float>, running: array<string, float>} $result
     */
    public static function profitOf(array $result): float
    {
        return round(array_sum($result['income']) - array_sum($result['direct']) - array_sum($result['running']), 2);
    }

    /**
     * Income and expenses of each month in a period.
     *
     * @return array<string, array{income: float, expenses: float}> by 'Y-m'
     */
    public function byMonth(Period $period, string $by = 'money'): array
    {
        $months = array_fill_keys($period->months(), ['income' => 0.0, 'expenses' => 0.0]);

        foreach ($this->entries($period->from, $period->to, $by) as $entry) {
            $months[$entry->month][$entry->part === 'income' ? 'income' : 'expenses'] += (float) $entry->amount;
        }

        return array_map(static fn (array $m): array => array_map(static fn (float $a): float => round($a, 2), $m), $months);
    }

    /**
     * Everything that makes up the profit, added up by month and name.
     *
     * @return list<object{month: string, part: string, name: string, amount: string}>
     */
    private function entries(string $from, string $to, string $by): array
    {
        $db      = db_connect();
        $id      = $this->org->id;
        $charges = $db->escape((string) ($db->table('expense_categories')->select('name')->where('organisation_id', $id)->where('code', 'charges')->get()->getRow()->name ?? 'Charges'));
        $net     = 'e.amount - COALESCE(e.tax_amount, 0)';
        $part    = "IF(c.is_direct = 1, 'direct', 'running'), COALESCE(c.name, 'Without a category')";

        $clientsAndExpenses = $by === 'money'
            ? "SELECT p.paid_on AS day, 'income' AS part, 'Clients' AS name, IF(p.kind = 'refund', -1, 1) * (p.amount + p.withheld) - {$this->vatInPayment()} AS amount
               FROM payments p WHERE p.organisation_id = {$id} AND p.voided_at IS NULL
               UNION ALL
               SELECT y.paid_on, {$part}, (y.amount + y.withheld) * ({$net}) / e.amount
               FROM expense_payments y JOIN expenses e ON e.id = y.expense_id LEFT JOIN expense_categories c ON c.id = e.category_id
               WHERE y.organisation_id = {$id} AND y.voided_at IS NULL"
            : "SELECT d.issue_date AS day, 'income' AS part, 'Clients' AS name, l.total_price AS amount
               FROM documents d JOIN document_lines l ON l.document_id = d.id
               WHERE d.organisation_id = {$id} AND d.type = 'invoice' AND d.sent_at IS NOT NULL AND d.voided_at IS NULL
               UNION ALL
               SELECT e.incurred_on, {$part}, {$net}
               FROM expenses e LEFT JOIN expense_categories c ON c.id = e.category_id
               WHERE e.organisation_id = {$id} AND e.voided_at IS NULL";

        return $db->query(
            "SELECT DATE_FORMAT(x.day, '%Y-%m') AS month, x.part, x.name, SUM(x.amount) AS amount FROM (
                {$clientsAndExpenses}
                UNION ALL
                SELECT y.paid_on, 'running', {$charges}, y.fee FROM expense_payments y WHERE y.organisation_id = {$id} AND y.voided_at IS NULL AND y.fee > 0
                UNION ALL
                SELECT m.moved_on, 'running', {$charges}, m.fee FROM account_moves m WHERE m.organisation_id = {$id} AND m.voided_at IS NULL AND m.fee > 0
                UNION ALL
                SELECT m.moved_on, 'income', 'Other income', m.amount FROM account_moves m WHERE m.organisation_id = {$id} AND m.voided_at IS NULL AND m.type = 'other_in'
                UNION ALL
                SELECT m.moved_on, 'running', 'Missing or found when checking a balance', IF(m.to_account_id IS NULL, m.amount, -m.amount)
                FROM account_moves m WHERE m.organisation_id = {$id} AND m.voided_at IS NULL AND m.type = 'correction'
             ) x WHERE x.day >= ? AND x.day <= ? GROUP BY month, x.part, x.name",
            [$from, $to],
        )->getResult();
    }

    /**
     * The VAT in a payment (p), which is not income: the VAT share of the
     * invoices it paid. What is not used for an invoice yet gets the usual
     * rate.
     */
    private function vatInPayment(): string
    {
        if (! $this->org->vat_registered) {
            return '0';
        }

        $rate = (float) $this->org->default_tax_rate;

        return "(COALESCE((SELECT SUM(a.amount * (1 - (SELECT SUM(l.total_price) / SUM(l.total_price + " . self::LINE_TAX . ')
                    FROM document_lines l WHERE l.document_id = a.document_id))) FROM payment_allocations a WHERE a.payment_id = p.id), 0)
                 + (IF(p.kind = \'refund\', -1, 1) * (p.amount + p.withheld)
                    - COALESCE((SELECT SUM(a.amount) FROM payment_allocations a WHERE a.payment_id = p.id), 0)) * ' . $rate . ' / ' . (100 + $rate) . ')';
    }

    /**
     * @return list<ReportTable>
     */
    public function profitTables(Period $period, string $by): array
    {
        $before = $period->previous();
        $now    = $this->result($period->from, $period->to, $by);
        $then   = $this->result($before->from, $before->to, $by);
        $table  = new ReportTable('Profit', ['' => 'text', $period->label() => 'money', $before->label() => 'money']);

        foreach (['income' => ['Income', 'Total income'], 'direct' => ['Costs of the work you sold', 'Total costs of the work'], 'running' => ['Running the business', 'Total running costs']] as $part => [$heading, $total]) {
            $table->heading($heading);
            foreach (array_keys($now[$part] + $then[$part]) as $name) {
                $table->row([$name, $now[$part][$name] ?? 0.0, $then[$part][$name] ?? 0.0]);
            }
            $table->total([$total, array_sum($now[$part]), array_sum($then[$part])]);

            if ($part === 'direct') {
                $left = static fn (array $r): float => array_sum($r['income']) - array_sum($r['direct']);
                $table->total(['Left after the work', $left($now), $left($then)]);
            }
        }
        $table->total(['Profit', self::profitOf($now), self::profitOf($then)], strong: true);

        $other = new ReportTable('Not part of the profit', ['' => 'text', $period->label() => 'money', $before->label() => 'money'],
            'What you take out is not a business expense, and what you put in or borrow is not income.');
        $moved = $this->moved($period->from, $period->to);
        $prior = $this->moved($before->from, $before->to);
        foreach (['Tax paid to KRA' => 'tax', 'Money you took out' => 'owner_out', 'Money you put in' => 'owner_in', 'Expenses you paid with your own money' => 'own', 'Loans received' => 'loan_in', 'Loans paid back' => 'loan_out'] as $label => $type) {
            if (($moved[$type] ?? 0) != 0 || ($prior[$type] ?? 0) != 0) {
                $other->row([$label, $moved[$type] ?? 0.0, $prior[$type] ?? 0.0]);
            }
        }

        return $other->rows === [] ? [$table] : [$table, $other];
    }

    /**
     * Money that moved without being income or an expense, by type, and as
     * 'own' the expenses that the owner paid with their own money.
     *
     * @return array<string, float>
     */
    private function moved(string $from, string $to): array
    {
        $rows = db_connect()->query(
            'SELECT type, SUM(amount) AS amount FROM account_moves WHERE organisation_id = ? AND voided_at IS NULL AND moved_on >= ? AND moved_on <= ? GROUP BY type
             UNION ALL
             SELECT "own", COALESCE(SUM(amount + fee), 0) FROM expense_payments WHERE organisation_id = ? AND voided_at IS NULL AND account_id IS NULL AND paid_on >= ? AND paid_on <= ?',
            [$this->org->id, $from, $to, $this->org->id, $from, $to],
        )->getResultArray();

        return array_map(static fn ($amount): float => round((float) $amount, 2), array_column($rows, 'amount', 'type'));
    }

    // ── Money in and out ───────────────────────────────────────────

    /**
     * @return list<ReportTable>
     */
    public function cashTables(Period $period): array
    {
        $ledger    = new Ledger($this->org->id);
        $dayBefore = (new DateTimeImmutable($period->from . ' -1 day'))->format('Y-m-d');
        $opening   = $ledger->balances($dayBefore);
        $closing   = $ledger->balances($period->to);
        $in        = $out = $kinds = [];

        foreach ($ledger->flows($period->from, $period->to) as $flow) {
            $in[$flow->account_id]  = ($in[$flow->account_id] ?? 0.0) + $flow->in;
            $out[$flow->account_id] = ($out[$flow->account_id] ?? 0.0) + $flow->out;
            $kinds[$flow->kind]     = ['in' => ($kinds[$flow->kind]['in'] ?? 0.0) + $flow->in, 'out' => ($kinds[$flow->kind]['out'] ?? 0.0) + $flow->out];
        }

        $accounts = new ReportTable('Accounts', ['Account' => 'text', 'At the start' => 'money', 'In' => 'money', 'Out' => 'money', 'At the end' => 'money']);
        foreach ($ledger->accounts(withClosed: true) as $account) {
            if (! isset($closing[$account->id])) {
                continue; // it did not exist yet
            }
            // An account that was added in this period starts with its opening balance.
            $accounts->row([$account->name, $opening[$account->id] ?? $account->opening_balance, $in[$account->id] ?? 0.0, $out[$account->id] ?? 0.0, $closing[$account->id]], route('accounts.show', $account));
        }
        $accounts->totals('Total');

        // Moving money between your own accounts is left out here.
        unset($kinds['transfer']);
        uasort($kinds, static fn (array $a, array $b): int => [$b['in'] > 0, $b['in'] + $b['out']] <=> [$a['in'] > 0, $a['in'] + $a['out']]);
        $what = new ReportTable('What it was', ['' => 'text', 'In' => 'money', 'Out' => 'money'], 'Moving money between your own accounts is left out.');
        foreach ($kinds as $kind => $sum) {
            $what->row([Ledger::label($kind), $sum['in'] ?: null, $sum['out'] ?: null]);
        }
        $what->totals('Total');

        return [$accounts, $what];
    }

    // ── Who owes what ──────────────────────────────────────────────

    /**
     * @return list<ReportTable>
     */
    public function owedToYouTables(): array
    {
        $rows = [];
        foreach (model(DocumentModel::class)->unpaid($this->org->id)->select('clients.name AS party')->join('clients', 'clients.id = documents.client_id')->asObject()->findAll() as $invoice) {
            $rows[] = [$invoice->party, route('clients.show', $invoice->client_id), $invoice->number, route('documents.show', $invoice->id), $invoice->issue_date, $invoice->due_date, (float) $invoice->owed];
        }

        $credit = Settlement::creditByClient($this->org->id);
        $tables = $this->agedTables($rows, 'Client', 'Invoice');

        if ($credit !== []) {
            $names = array_column(db_connect()->table('clients')->select('id, name')->whereIn('id', array_keys($credit))->get()->getResultArray(), 'name', 'id');
            $table = new ReportTable('Paid in advance', ['Client' => 'text', 'Credit' => 'money'], 'Money clients paid that no invoice has used yet.');
            arsort($credit);
            foreach ($credit as $id => $amount) {
                $table->row([$names[$id] ?? '', $amount], route('clients.show', $id));
            }
            $tables[] = $table->totals('Total');
        }

        return $tables;
    }

    /**
     * @return list<ReportTable>
     */
    public function youOweTables(): array
    {
        $rows = [];
        foreach (model(ExpenseModel::class)->unpaid($this->org->id)->select('suppliers.name AS party')->join('suppliers', 'suppliers.id = expenses.supplier_id', 'left')->asObject()->findAll() as $expense) {
            $rows[] = [$expense->party ?? 'No name given', $expense->supplier_id === null ? null : route('suppliers.show', $expense->supplier_id), $expense->title, route('expenses.show', $expense->id), $expense->incurred_on, $expense->due_on, (float) $expense->owed];
        }

        $tables = $this->agedTables($rows, 'Paid to', 'What for');
        $tax    = $this->taxToPassOn();

        if ($tax > 0) {
            $table    = new ReportTable('To KRA', ['' => 'text', 'Amount' => 'money'], 'Tax you kept back when you paid freelancers. It must be paid to KRA for them.');
            $tables[] = $table->row(['Tax kept back, not paid to KRA yet', $tax]);
        }

        return $tables;
    }

    /**
     * Tax kept back from freelancers that KRA did not get yet.
     */
    public function taxToPassOn(): float
    {
        $row = db_connect()->query(
            'SELECT (SELECT COALESCE(SUM(withheld), 0) FROM expense_payments WHERE organisation_id = ? AND voided_at IS NULL)
                  - (SELECT COALESCE(SUM(amount), 0) FROM account_moves WHERE organisation_id = ? AND voided_at IS NULL AND type = "tax_withheld") AS amount',
            [$this->org->id, $this->org->id],
        )->getRow();

        return max(0.0, round((float) $row->amount, 2));
    }

    /**
     * Unpaid amounts by how late they are: added up for each party, and one by
     * one.
     *
     * @param list<array{string, string|null, string, string, string, string|null, float}> $rows party, its link, what, its link, date, due date, amount
     *
     * @return list<ReportTable>
     */
    private function agedTables(array $rows, string $partyLabel, string $whatLabel): array
    {
        $today   = new DateTimeImmutable(Time::today()->toDateString());
        $parties = [];
        $links   = [];
        $list    = new ReportTable('One by one', [$partyLabel => 'text', $whatLabel => 'text', 'Date' => 'date', 'Due' => 'date', 'Days late' => 'number', 'Still to pay' => 'money']);

        foreach ($rows as [$party, $partyUrl, $what, $whatUrl, $date, $due, $amount]) {
            $late = $due === null ? 0 : (int) (new DateTimeImmutable($due))->diff($today)->format('%r%a');
            foreach (self::AGES as $i => [, $first, $last]) {
                if ($late >= $first && $late <= $last) {
                    $parties[$party][$i] = ($parties[$party][$i] ?? 0.0) + $amount;
                }
            }
            $links[$party] = $partyUrl;
            $list->row([$party, $what, $date, $due, max(0, $late) ?: null, $amount], $whatUrl, linked: 1);
        }

        uasort($parties, static fn (array $a, array $b): int => array_sum($b) <=> array_sum($a));
        $labels = array_column(self::AGES, 0);
        $table  = new ReportTable('In all', [$partyLabel => 'text'] + array_fill_keys($labels, 'money') + ['Total' => 'money']);
        foreach ($parties as $party => $ages) {
            $table->row([(string) $party, ...array_map(static fn (int $i): ?float => $ages[$i] ?? null, array_keys(self::AGES)), array_sum($ages)], $links[$party]);
        }

        return [$table->totals('Total'), $list->totals('Total', only: ['Still to pay'])];
    }

    // ── Sales ──────────────────────────────────────────────────────

    /**
     * What was sold in a period, before VAT: to whom, and what.
     *
     * @return list<ReportTable>
     */
    public function salesTables(Period $period): array
    {
        $db    = db_connect();
        $args  = [$this->org->id, $period->from, $period->to];
        $sent  = "d.organisation_id = ? AND d.type = 'invoice' AND d.sent_at IS NOT NULL AND d.voided_at IS NULL AND d.issue_date >= ? AND d.issue_date <= ?";
        $sales = $db->query("SELECT c.id, c.name, COALESCE(sold.invoices, 0) AS invoices, COALESCE(sold.net, 0) AS net, COALESCE(spent.net, 0) AS cost
            FROM clients c
            LEFT JOIN (SELECT d.client_id, COUNT(DISTINCT d.id) AS invoices, SUM(l.total_price) AS net
                FROM documents d JOIN document_lines l ON l.document_id = d.id WHERE {$sent} GROUP BY d.client_id) sold ON sold.client_id = c.id
            LEFT JOIN (SELECT COALESCE(p.client_id, d.client_id) AS client_id, SUM(e.amount - COALESCE(e.tax_amount, 0)) AS net
                FROM expenses e LEFT JOIN projects p ON p.id = e.project_id LEFT JOIN documents d ON d.id = e.document_id
                WHERE e.organisation_id = ? AND e.voided_at IS NULL AND e.incurred_on >= ? AND e.incurred_on <= ? AND (e.project_id IS NOT NULL OR e.document_id IS NOT NULL)
                GROUP BY 1) spent ON spent.client_id = c.id
            WHERE sold.client_id IS NOT NULL OR spent.client_id IS NOT NULL
            ORDER BY net DESC, c.name", [...$args, ...$args])->getResultArray();

        $clients = new ReportTable('By client', ['Client' => 'text', 'Invoices' => 'number', 'Sales' => 'money', 'Spent on their work' => 'money', 'Left' => 'money', 'Left %' => 'percent'],
            'Sales are the invoices you sent, before VAT. What you spent is counted when the expense belongs to one of their projects or invoices.');
        foreach ($sales as $row) {
            $clients->row([$row['name'], (int) $row['invoices'], (float) $row['net'], ...self::left((float) $row['net'], (float) $row['cost'])], route('clients.show', $row['id']));
        }
        if ($sales !== []) {
            [$invoices, $net, $cost] = array_map(static fn (string $column): float => round(array_sum(array_column($sales, $column)), 2), ['invoices', 'net', 'cost']);
            $clients->total(['Total', $invoices, $net, ...self::left($net, $cost)]);
        }

        $items = new ReportTable('By product or service', ['What' => 'text', 'How many' => 'number', 'Sales' => 'money', 'Buying price' => 'money', 'Left' => 'money', 'Left %' => 'percent'],
            'The buying price is only known for lines where you filled it in.');
        foreach ($db->query("SELECT l.name, SUM(l.quantity) AS quantity, SUM(l.total_price) AS net, SUM(l.quantity * l.unit_cost) AS cost
            FROM documents d JOIN document_lines l ON l.document_id = d.id WHERE {$sent} GROUP BY l.name ORDER BY net DESC", $args)->getResult() as $row) {
            $items->row([$row->name, (float) $row->quantity, (float) $row->net, ...($row->cost === null ? [null, null, null] : self::left((float) $row->net, (float) $row->cost))]);
        }

        return [$clients, $items->totals('Total', only: ['Sales'])];
    }

    /**
     * @return array{float, float, float|null} the cost, what is left, and that as a part of the sales
     */
    private static function left(float $sales, float $cost): array
    {
        return [$cost, round($sales - $cost, 2), $sales > 0 ? ($sales - $cost) / $sales : null];
    }

    // ── Tax ────────────────────────────────────────────────────────

    /**
     * What a tax return asks for. It does not work out any tax.
     *
     * @return list<ReportTable>
     */
    public function taxTables(Period $period): array
    {
        $db   = db_connect();
        $args = [$this->org->id, $period->from, $period->to];
        $by   = static fn (string $sql): array => array_column($db->query($sql, $args)->getResultArray(), null, 'month');

        $invoiced = $by("SELECT DATE_FORMAT(d.issue_date, '%Y-%m') AS month, SUM(l.total_price) AS net, SUM(" . self::LINE_TAX . ") AS vat
            FROM documents d JOIN document_lines l ON l.document_id = d.id
            WHERE d.organisation_id = ? AND d.type = 'invoice' AND d.sent_at IS NOT NULL AND d.voided_at IS NULL AND d.issue_date >= ? AND d.issue_date <= ? GROUP BY 1");
        $received = $by("SELECT DATE_FORMAT(paid_on, '%Y-%m') AS month, SUM(IF(kind = 'refund', -1, 1) * (amount + withheld)) AS total, SUM(withheld) AS withheld
            FROM payments WHERE organisation_id = ? AND voided_at IS NULL AND paid_on >= ? AND paid_on <= ? GROUP BY 1");
        $spent = $by("SELECT DATE_FORMAT(incurred_on, '%Y-%m') AS month, SUM(amount) AS total, SUM(IF(COALESCE(etims_number, '') = '', amount, 0)) AS without, SUM(tax_amount) AS vat
            FROM expenses WHERE organisation_id = ? AND voided_at IS NULL AND incurred_on >= ? AND incurred_on <= ? GROUP BY 1");

        $months = new ReportTable('Month by month', ['Month' => 'text', 'Invoiced' => 'money', 'Received' => 'money', 'Expenses' => 'money', 'Of which without eTIMS invoice' => 'money'],
            'Invoiced is before VAT. Received includes tax that clients kept back, less what you gave back to clients.');
        $year = $period->months();
        foreach ($year as $month) {
            $months->row([(new DateTimeImmutable("{$month}-01"))->format('M Y'), (float) ($invoiced[$month]['net'] ?? 0), (float) ($received[$month]['total'] ?? 0), (float) ($spent[$month]['total'] ?? 0), (float) ($spent[$month]['without'] ?? 0)]);
        }
        $tables = [$months->totals('Total')];

        if ($this->org->vat_registered) {
            $vat = new ReportTable('VAT', ['Month' => 'text', 'On your invoices' => 'money', 'On your expenses' => 'money', 'Difference' => 'money'], 'By the date of the invoice. Only VAT you filled in with an expense is counted.');
            foreach ($year as $month) {
                [$out, $in] = [(float) ($invoiced[$month]['vat'] ?? 0), (float) ($spent[$month]['vat'] ?? 0)];
                $vat->row([(new DateTimeImmutable("{$month}-01"))->format('M Y'), $out, $in, $out - $in]);
            }
            $tables[] = $vat->totals('Total');
        }

        $kept = new ReportTable('Tax that clients kept back', ['Date' => 'date', 'Client' => 'text', 'Certificate' => 'text', 'Paid to you' => 'money', 'Kept back' => 'money'],
            'You can take this off your own income tax. Ask for a certificate for each.');
        foreach ($db->query('SELECT p.id, p.paid_on, c.name, p.certificate, p.amount, p.withheld FROM payments p JOIN clients c ON c.id = p.client_id
            WHERE p.organisation_id = ? AND p.voided_at IS NULL AND p.withheld > 0 AND p.paid_on >= ? AND p.paid_on <= ? ORDER BY p.paid_on, p.id', $args)->getResult() as $row) {
            $kept->row([$row->paid_on, $row->name, $row->certificate ?? 'No certificate yet', (float) $row->amount, (float) $row->withheld], route('payments.show', $row->id), linked: 1);
        }
        if ($kept->rows !== []) {
            $tables[] = $kept->totals('Total', only: ['Paid to you', 'Kept back']);
        }

        $withheld = $db->query('SELECT COALESCE(SUM(withheld), 0) AS amount FROM expense_payments WHERE organisation_id = ? AND voided_at IS NULL AND paid_on >= ? AND paid_on <= ?', $args)->getRow()->amount;
        $moved    = $this->moved($period->from, $period->to);
        $kra      = new ReportTable('Between you and KRA', ['' => 'text', 'Amount' => 'money']);
        $kra->row(['Tax you paid for the business', $moved['tax'] ?? 0.0]);
        $kra->row(['Tax you kept back from freelancers in this period', (float) $withheld]);
        $kra->row(['Tax kept back that you passed on in this period', $moved['tax_withheld'] ?? 0.0]);
        $kra->row(['Tax kept back that is still to be passed on, today', $this->taxToPassOn()]);

        return [...$tables, $kra];
    }

    /**
     * What was invoiced in the 12 months up to and including this one, before
     * VAT: the figure that decides whether VAT registration is needed.
     */
    public function invoicedInTwelveMonths(): float
    {
        $start = Time::today()->setDay(1)->subMonths(11)->toDateString();
        $row   = db_connect()->query(
            "SELECT COALESCE(SUM(l.total_price), 0) AS net FROM documents d JOIN document_lines l ON l.document_id = d.id
             WHERE d.organisation_id = ? AND d.type = 'invoice' AND d.sent_at IS NOT NULL AND d.voided_at IS NULL AND d.issue_date >= ? AND d.issue_date <= ?",
            [$this->org->id, $start, Time::today()->toDateString()],
        )->getRow();

        return round((float) $row->net, 2);
    }
}
