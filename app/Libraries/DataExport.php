<?php

namespace App\Libraries;

use App\Entities\AccountMove;
use App\Entities\Document;
use App\Entities\Organisation;
use App\Entities\Payment;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;

/**
 * All records of an organisation in one Excel file: for an accountant, or to
 * keep a copy. What was cancelled is in it too, marked as such.
 */
class DataExport
{
    private const CANCELLED = "IF(%1\$s.voided_at IS NULL, NULL, COALESCE(%1\$s.void_reason, 'Yes'))";

    public function __construct(private readonly Organisation $org, private readonly Period $period)
    {
    }

    /**
     * The lists of names are complete; what has a date is from the period.
     *
     * @return list<ReportTable>
     */
    public function tables(): array
    {
        [$id, $from, $to] = [$this->org->id, $this->period->from, $this->period->to];

        return [
            $this->table('Documents', ['Number' => 'text', 'Type' => 'text', 'Date' => 'date', 'Due' => 'date', 'Client' => 'text', 'Project' => 'text', 'Before VAT' => 'money', 'VAT' => 'money', 'Total' => 'money', 'Paid' => 'money', 'Sent' => 'date', 'eTIMS number' => 'text', 'Cancelled' => 'text'],
                'SELECT documents.number, documents.type, documents.issue_date, documents.due_date, c.name AS client, p.title,
                    (SELECT SUM(l.total_price) FROM document_lines l WHERE l.document_id = documents.id) AS net,
                    (SELECT SUM(ROUND(l.total_price * l.tax_rate / 100, 2)) FROM document_lines l WHERE l.document_id = documents.id) AS vat,
                    ' . DocumentModel::TOTAL . ' AS total, ' . DocumentModel::PAID . ' AS paid, documents.sent_at, documents.etims_number, ' . sprintf(self::CANCELLED, 'documents') . ' AS cancelled
                 FROM documents JOIN clients c ON c.id = documents.client_id LEFT JOIN projects p ON p.id = documents.project_id
                 WHERE documents.organisation_id = ? AND documents.issue_date >= ? AND documents.issue_date <= ? ORDER BY documents.issue_date, documents.id',
                [$id, $from, $to], ['type' => Document::TYPES]),

            $this->table('Document lines', ['Document' => 'text', 'What' => 'text', 'Description' => 'text', 'How many' => 'number', 'Price' => 'money', 'Total' => 'money', 'VAT %' => 'number', 'Buying price' => 'money'],
                'SELECT d.number, l.name, l.description, l.quantity, l.unit_price, l.total_price, l.tax_rate, l.unit_cost
                 FROM document_lines l JOIN documents d ON d.id = l.document_id
                 WHERE d.organisation_id = ? AND d.issue_date >= ? AND d.issue_date <= ? ORDER BY d.issue_date, d.id, l.sort_order, l.id',
                [$id, $from, $to]),

            $this->table('Payments', ['Date' => 'date', 'Client' => 'text', 'Project' => 'text', 'Kind' => 'text', 'Amount' => 'money', 'Tax kept back' => 'money', 'Certificate' => 'text', 'How' => 'text', 'Account' => 'text', 'Reference' => 'text', 'Invoices' => 'text', 'Notes' => 'text', 'Cancelled' => 'text'],
                "SELECT y.paid_on, c.name AS client, p.title, y.kind, IF(y.kind = 'refund', -y.amount, y.amount) AS amount, y.withheld, y.certificate, y.method, a.name AS account, y.reference,
                    (SELECT GROUP_CONCAT(d.number ORDER BY t.id SEPARATOR ', ') FROM payment_allocations t JOIN documents d ON d.id = t.document_id WHERE t.payment_id = y.id AND t.amount > 0) AS invoices,
                    y.notes, " . sprintf(self::CANCELLED, 'y') . ' AS cancelled
                 FROM payments y JOIN clients c ON c.id = y.client_id LEFT JOIN projects p ON p.id = y.project_id LEFT JOIN accounts a ON a.id = y.account_id
                 WHERE y.organisation_id = ? AND y.paid_on >= ? AND y.paid_on <= ? ORDER BY y.paid_on, y.id',
                [$id, $from, $to], ['kind' => Payment::KINDS, 'method' => Payment::METHODS]),

            $this->table('Expenses', ['Date' => 'date', 'What' => 'text', 'Paid to' => 'text', 'Category' => 'text', 'Project' => 'text', 'Amount' => 'money', 'Of which VAT' => 'money', 'Currency' => 'text', 'Amount in it' => 'money', 'Paid' => 'money', 'Pay by' => 'date', 'Reference' => 'text', 'eTIMS number' => 'text', 'Notes' => 'text', 'Cancelled' => 'text'],
                'SELECT expenses.incurred_on, expenses.title, s.name AS supplier, c.name AS category, p.title AS project, expenses.amount, expenses.tax_amount, expenses.foreign_currency, expenses.foreign_amount,
                    ' . ExpenseModel::PAID . ' AS paid, expenses.due_on, expenses.reference, expenses.etims_number, expenses.notes, ' . sprintf(self::CANCELLED, 'expenses') . ' AS cancelled
                 FROM expenses LEFT JOIN suppliers s ON s.id = expenses.supplier_id LEFT JOIN expense_categories c ON c.id = expenses.category_id LEFT JOIN projects p ON p.id = expenses.project_id
                 WHERE expenses.organisation_id = ? AND expenses.incurred_on >= ? AND expenses.incurred_on <= ? ORDER BY expenses.incurred_on, expenses.id',
                [$id, $from, $to]),

            $this->table('Payments for expenses', ['Date' => 'date', 'What' => 'text', 'Paid to' => 'text', 'Amount' => 'money', 'Tax kept back' => 'money', 'Charges' => 'money', 'Account' => 'text', 'Reference' => 'text', 'Cancelled' => 'text'],
                "SELECT y.paid_on, e.title, s.name AS supplier, y.amount, y.withheld, y.fee, COALESCE(a.name, 'My own money') AS account, y.reference, " . sprintf(self::CANCELLED, 'y') . ' AS cancelled
                 FROM expense_payments y JOIN expenses e ON e.id = y.expense_id LEFT JOIN suppliers s ON s.id = e.supplier_id LEFT JOIN accounts a ON a.id = y.account_id
                 WHERE y.organisation_id = ? AND y.paid_on >= ? AND y.paid_on <= ? ORDER BY y.paid_on, y.id',
                [$id, $from, $to]),

            $this->table('Money moved', ['Date' => 'date', 'What' => 'text', 'From' => 'text', 'To' => 'text', 'Amount' => 'money', 'Charges' => 'money', 'Reference' => 'text', 'Description' => 'text', 'Cancelled' => 'text'],
                'SELECT m.moved_on, m.type, f.name AS from_name, t.name AS to_name, m.amount, m.fee, m.reference, m.description, ' . sprintf(self::CANCELLED, 'm') . ' AS cancelled
                 FROM account_moves m LEFT JOIN accounts f ON f.id = m.from_account_id LEFT JOIN accounts t ON t.id = m.to_account_id
                 WHERE m.organisation_id = ? AND m.moved_on >= ? AND m.moved_on <= ? ORDER BY m.moved_on, m.id',
                [$id, $from, $to], ['type' => array_map(static fn (array $type): string => $type[0], AccountMove::TYPES)]),

            $this->accountBook(),

            $this->table('Clients', ['Name' => 'text', 'Email' => 'text', 'Phone' => 'text', 'KRA PIN' => 'text', 'Address' => 'text'],
                'SELECT name, email, phone, kra_pin, address FROM clients WHERE organisation_id = ? ORDER BY name, id', [$id]),

            $this->table('Projects', ['Project' => 'text', 'Client' => 'text', 'Status' => 'text', 'Agreed price' => 'money', 'Due' => 'date', 'Description' => 'text'],
                'SELECT p.title, c.name, p.status, p.value, p.due_date, p.description FROM projects p JOIN clients c ON c.id = p.client_id WHERE p.organisation_id = ? ORDER BY p.id', [$id]),

            $this->table('Suppliers', ['Name' => 'text', 'Type' => 'text', 'Phone' => 'text', 'Email' => 'text', 'KRA PIN' => 'text', 'How to pay' => 'text', 'Notes' => 'text'],
                'SELECT name, type, phone, email, kra_pin, pay_to, notes FROM suppliers WHERE organisation_id = ? ORDER BY name, id', [$id]),

            $this->table('Products and services', ['Name' => 'text', 'Type' => 'text', 'Price' => 'money', 'Buying price' => 'money', 'VAT %' => 'number', 'Description' => 'text'],
                'SELECT name, type, unit_price, unit_cost, tax_rate, description FROM items WHERE organisation_id = ? ORDER BY name, id', [$id]),

            $this->table('Repeat services', ['Client' => 'text', 'Service' => 'text', 'How many' => 'number', 'Price' => 'money', 'How often' => 'text', 'Next' => 'date', 'Status' => 'text'],
                'SELECT c.name AS client, s.name, s.quantity, s.unit_price, s.period, s.next_on, s.status FROM subscriptions s JOIN clients c ON c.id = s.client_id WHERE s.organisation_id = ? ORDER BY c.name, s.id',
                [$id], ['period' => RepeatPeriod::LABELS]),
        ];
    }

    /**
     * Every entry of every account, with the balance after it.
     */
    private function accountBook(): ReportTable
    {
        $ledger = new Ledger($this->org->id);
        $table  = new ReportTable('Account entries', ['Account' => 'text', 'Date' => 'date', 'What' => 'text', 'Details' => 'text', 'Reference' => 'text', 'In' => 'money', 'Out' => 'money', 'Balance' => 'money']);

        foreach ($ledger->accounts(withClosed: true) as $account) {
            $table->row([$account->name, $account->opened_on, 'Starting balance', null, null, null, null, $account->opening_balance]);

            foreach (array_reverse($ledger->history($account, $this->period->from, $this->period->to)) as $entry) {
                $table->row([
                    $account->name, $entry->day, $entry->label, implode(' · ', array_filter([$entry->party, $entry->details])), $entry->reference,
                    $entry->amount > 0 ? $entry->amount : null, $entry->amount < 0 ? -$entry->amount : null, $entry->balance,
                ]);
            }
        }

        return $table;
    }

    /**
     * @param array<string, string>                $columns label => type, in the order of the query's columns
     * @param list<mixed>                          $binds
     * @param array<string, array<string, string>> $words   a column of the query => what its values mean
     */
    private function table(string $title, array $columns, string $sql, array $binds, array $words = []): ReportTable
    {
        $table = new ReportTable($title, $columns);

        foreach (db_connect()->query($sql, $binds)->getResultArray() as $row) {
            foreach ($words as $column => $meaning) {
                $row[$column] = $meaning[$row[$column]] ?? $row[$column];
            }
            $table->row(array_values($row));
        }

        return $table;
    }
}
