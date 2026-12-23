<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Billing beyond projects: products and services with their prices, services
 * that are invoiced every month or year, and invoices and payments that belong
 * to a client and need no project. A payment can pay several invoices
 * (payment_allocations), and what is left of it is the client's credit.
 *
 * Rolling back gives documents and payments a project again: the ones without
 * get one called "Sales without a project".
 */
class ExtendBilling extends Migration
{
    private const OPTIONS       = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    private const NO_PROJECT    = 'Sales without a project';
    private const KINDS         = '"deposit", "part_payment", "balance", "installment", "refund"';

    public function up(): void
    {
        $this->db->query('ALTER TABLE organisations
            ADD invoice_due_days SMALLINT UNSIGNED NOT NULL DEFAULT 14,
            ADD quote_valid_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            ADD invoice_notes TEXT NULL');

        // unit_cost: what one costs the business. Never shown to clients.
        $this->db->query('CREATE TABLE items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            type ENUM("service", "product") NOT NULL DEFAULT "service",
            name VARCHAR(255) NOT NULL,
            description TEXT NULL,
            unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
            unit_cost DECIMAL(15,2) NULL,
            tax_rate DECIMAL(5,2) NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY items_organisation_name_index (organisation_id, name),
            CONSTRAINT items_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
        ) ' . self::OPTIONS);

        // A service a client pays for every month or year. Its invoice is
        // prepared days_before days before next_on.
        $this->db->query('CREATE TABLE subscriptions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            client_id BIGINT UNSIGNED NOT NULL,
            item_id BIGINT UNSIGNED NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT NULL,
            quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
            unit_price DECIMAL(15,2) NOT NULL,
            unit_cost DECIMAL(15,2) NULL,
            tax_rate DECIMAL(5,2) NULL,
            period ENUM("month", "quarter", "half_year", "year") NOT NULL DEFAULT "month",
            next_on DATE NOT NULL,
            anchor_day TINYINT UNSIGNED NOT NULL,
            days_before SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM("active", "paused", "ended") NOT NULL DEFAULT "active",
            notes TEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY subscriptions_next_index (organisation_id, status, next_on),
            CONSTRAINT subscriptions_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
            CONSTRAINT subscriptions_client_id_foreign FOREIGN KEY (client_id) REFERENCES clients (id),
            CONSTRAINT subscriptions_item_id_foreign FOREIGN KEY (item_id) REFERENCES items (id) ON DELETE SET NULL
        ) ' . self::OPTIONS);

        // ── documents ──────────────────────────────────────────────
        // source_id: the quote an invoice came from, or the invoice a
        // delivery note is for. accepted: the client's answer to a quote.
        $this->db->query('ALTER TABLE documents
            ADD client_id BIGINT UNSIGNED NULL AFTER organisation_id,
            MODIFY project_id BIGINT UNSIGNED NULL,
            ADD source_id BIGINT UNSIGNED NULL AFTER payment_id,
            ADD accepted TINYINT(1) NULL AFTER sent_at,
            ADD answered_at DATETIME NULL AFTER accepted,
            ADD reminded_at DATETIME NULL AFTER answered_at,
            ADD share_token VARCHAR(64) NULL AFTER reminded_at,
            ADD etims_number VARCHAR(100) NULL AFTER share_token,
            ADD etims_link VARCHAR(500) NULL AFTER etims_number,
            ADD voided_at DATETIME NULL,
            ADD void_reason VARCHAR(255) NULL');
        $this->db->query('UPDATE documents d JOIN projects p ON p.id = d.project_id SET d.client_id = p.client_id');
        $this->db->query('ALTER TABLE documents
            MODIFY client_id BIGINT UNSIGNED NOT NULL,
            ADD UNIQUE KEY documents_share_token_unique (share_token),
            ADD KEY documents_issued_index (organisation_id, type, issue_date),
            ADD CONSTRAINT documents_client_id_foreign FOREIGN KEY (client_id) REFERENCES clients (id),
            ADD CONSTRAINT documents_source_id_foreign FOREIGN KEY (source_id) REFERENCES documents (id) ON DELETE SET NULL');

        $this->db->query('ALTER TABLE document_lines
            ADD item_id BIGINT UNSIGNED NULL AFTER document_id,
            ADD subscription_id BIGINT UNSIGNED NULL AFTER item_id,
            ADD unit_cost DECIMAL(15,2) NULL AFTER unit_price,
            ADD CONSTRAINT document_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES items (id) ON DELETE SET NULL,
            ADD CONSTRAINT document_lines_subscription_id_foreign FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE SET NULL');

        // ── payments ───────────────────────────────────────────────
        // withheld: tax the client kept back and paid to KRA in our name. It
        // settles the invoice too, but is not money received.
        $this->db->query('ALTER TABLE payments
            ADD client_id BIGINT UNSIGNED NULL AFTER organisation_id,
            MODIFY project_id BIGINT UNSIGNED NULL,
            ADD account_id BIGINT UNSIGNED NULL AFTER installment_id,
            ADD refund_of BIGINT UNSIGNED NULL AFTER account_id,
            MODIFY kind ENUM(' . self::KINDS . ', "full") NOT NULL DEFAULT "part_payment",
            ADD withheld DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER amount,
            ADD certificate VARCHAR(100) NULL AFTER withheld,
            ADD voided_at DATETIME NULL,
            ADD void_reason VARCHAR(255) NULL');
        $this->db->query('UPDATE payments y JOIN projects p ON p.id = y.project_id SET y.client_id = p.client_id');
        $this->db->query('ALTER TABLE payments
            MODIFY client_id BIGINT UNSIGNED NOT NULL,
            ADD KEY payments_paid_index (organisation_id, paid_on),
            ADD CONSTRAINT payments_client_id_foreign FOREIGN KEY (client_id) REFERENCES clients (id),
            ADD CONSTRAINT payments_account_id_foreign FOREIGN KEY (account_id) REFERENCES accounts (id),
            ADD CONSTRAINT payments_refund_of_foreign FOREIGN KEY (refund_of) REFERENCES payments (id)');

        $this->db->query('CREATE TABLE payment_allocations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            payment_id BIGINT UNSIGNED NOT NULL,
            document_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            UNIQUE KEY payment_allocations_unique (payment_id, document_id),
            CONSTRAINT payment_allocations_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE CASCADE,
            CONSTRAINT payment_allocations_document_id_foreign FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE CASCADE
        ) ' . self::OPTIONS);
        $this->allocateOldPayments();
        $this->db->query('ALTER TABLE payments DROP FOREIGN KEY payments_document_id_foreign');
        $this->db->query('ALTER TABLE payments DROP COLUMN document_id');
        $this->db->resetDataCache();
    }

    /**
     * Work out what the payments recorded so far have paid. Three things were
     * wrong before: a refund counted as money received, a payment recorded
     * without choosing an invoice left it unpaid, and an invoice could be paid
     * more than its total.
     *
     * Every payment keeps its link to the document it was recorded for, if
     * need be with an amount of 0.
     */
    private function allocateOldPayments(): void
    {
        $payments = $this->db->query('SELECT id, project_id, document_id, kind, amount, paid_on FROM payments ORDER BY paid_on, id')->getResult();
        $received = array_filter($payments, static fn ($p) => $p->kind !== 'refund');

        // A refund takes back (part of) the latest payment that covers it.
        foreach ($payments as $refund) {
            if ($refund->kind !== 'refund') {
                continue;
            }
            $sameSale = array_filter(array_reverse($received), static fn ($p) => $refund->document_id !== null
                ? $p->document_id === $refund->document_id
                : $p->project_id === $refund->project_id);
            $covering = array_filter($sameSale, static fn ($p) => $p->amount >= $refund->amount);

            if ($covering !== []) {
                $this->db->table('payments')->where('id', $refund->id)->update(['refund_of' => reset($covering)->id]);
                $sameSale = $covering;
            }
            $left           = $refund->amount;
            $refund->amount = 0;
            foreach ($sameSale as $payment) {
                $part             = min($left, $payment->amount);
                $payment->amount -= $part;
                $left -= $part;
            }
        }

        $owed = [];
        foreach ($this->db->query('SELECT d.id, d.project_id, d.sent_at,
                COALESCE((SELECT SUM(l.total_price + ROUND(l.total_price * l.tax_rate / 100, 2)) FROM document_lines l WHERE l.document_id = d.id), 0) AS balance
            FROM documents d WHERE d.type = "invoice" ORDER BY d.issue_date, d.id')->getResult() as $invoice) {
            $owed[$invoice->id] = $invoice;
        }

        $allocate = function (object $payment, int|string $documentId) use ($owed): void {
            $invoice = $owed[$documentId] ?? null; // null: a quote pays nothing
            $part    = $invoice === null ? 0 : max(0, min(round($payment->amount, 2), round($invoice->balance, 2)));

            if ($part > 0 || $payment->document_id === $documentId) {
                $this->db->table('payment_allocations')->insert(['payment_id' => $payment->id, 'document_id' => $documentId, 'amount' => $part]);
            }
            if ($part > 0) {
                $payment->amount  -= $part;
                $invoice->balance -= $part;

                if ($invoice->sent_at === null) { // money was received for it, so it was sent
                    $invoice->sent_at = $payment->paid_on;
                    $this->db->table('documents')->where('id', $invoice->id)->update(['sent_at' => $invoice->sent_at]);
                }
            }
        };

        foreach ($payments as $payment) {
            if ($payment->document_id !== null) {
                $allocate($payment, $payment->document_id);
            }
        }

        foreach ($owed as $invoice) {
            foreach ($received as $payment) {
                if ($invoice->sent_at !== null && $payment->project_id === $invoice->project_id && $payment->document_id !== $invoice->id) {
                    $allocate($payment, $invoice->id);
                }
            }
        }
    }

    public function down(): void
    {
        // Cancelled records would count again.
        $this->db->query('UPDATE payments r LEFT JOIN payments p ON p.id = r.refund_of SET r.refund_of = NULL WHERE p.voided_at IS NOT NULL OR r.voided_at IS NOT NULL');
        foreach (['payments', 'documents'] as $table) {
            $this->db->query("DELETE FROM {$table} WHERE voided_at IS NOT NULL");
        }
        $this->giveEverythingAProject();

        // ── payments ───────────────────────────────────────────────
        $this->db->query('ALTER TABLE payments ADD document_id BIGINT UNSIGNED NULL AFTER project_id');
        // The first allocation is the document the payment was recorded for.
        $this->db->query('UPDATE payments p
            JOIN (SELECT payment_id, MIN(id) AS id FROM payment_allocations GROUP BY payment_id) f ON f.payment_id = p.id
            JOIN payment_allocations a ON a.id = f.id SET p.document_id = a.document_id');
        $this->db->query('UPDATE payments r JOIN payments p ON p.id = r.refund_of SET r.document_id = p.document_id WHERE r.document_id IS NULL');
        $this->db->query('DROP TABLE payment_allocations');
        $this->db->query('UPDATE payments SET kind = "balance" WHERE kind = "full"');
        $this->db->query('ALTER TABLE payments
            DROP FOREIGN KEY payments_client_id_foreign,
            DROP FOREIGN KEY payments_account_id_foreign,
            DROP FOREIGN KEY payments_refund_of_foreign');
        $this->db->query('ALTER TABLE payments
            DROP KEY payments_paid_index,
            DROP COLUMN client_id, DROP COLUMN account_id, DROP COLUMN refund_of, DROP COLUMN withheld,
            DROP COLUMN certificate, DROP COLUMN voided_at, DROP COLUMN void_reason,
            MODIFY project_id BIGINT UNSIGNED NOT NULL,
            MODIFY kind ENUM(' . self::KINDS . ') NOT NULL DEFAULT "part_payment",
            ADD CONSTRAINT payments_document_id_foreign FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE SET NULL');

        // ── documents ──────────────────────────────────────────────
        $this->db->query('ALTER TABLE document_lines
            DROP FOREIGN KEY document_lines_item_id_foreign,
            DROP FOREIGN KEY document_lines_subscription_id_foreign');
        $this->db->query('ALTER TABLE document_lines DROP COLUMN item_id, DROP COLUMN subscription_id, DROP COLUMN unit_cost');
        $this->db->query('ALTER TABLE documents
            DROP FOREIGN KEY documents_client_id_foreign,
            DROP FOREIGN KEY documents_source_id_foreign');
        $this->db->query('ALTER TABLE documents
            DROP KEY documents_share_token_unique,
            DROP KEY documents_issued_index,
            DROP COLUMN client_id, DROP COLUMN source_id, DROP COLUMN accepted, DROP COLUMN answered_at,
            DROP COLUMN reminded_at, DROP COLUMN share_token, DROP COLUMN etims_number, DROP COLUMN etims_link,
            DROP COLUMN voided_at, DROP COLUMN void_reason,
            MODIFY project_id BIGINT UNSIGNED NOT NULL');

        $this->db->query('DROP TABLE subscriptions');
        $this->db->query('DROP TABLE items');
        $this->db->query('ALTER TABLE organisations DROP COLUMN invoice_due_days, DROP COLUMN quote_valid_days, DROP COLUMN invoice_notes');
        $this->db->resetDataCache();
    }

    private function giveEverythingAProject(): void
    {
        $this->db->query('INSERT INTO projects (organisation_id, client_id, title, status, created_at, updated_at)
            SELECT organisation_id, client_id, ?, "active", NOW(), NOW() FROM (
                SELECT organisation_id, client_id FROM documents WHERE project_id IS NULL
                UNION SELECT organisation_id, client_id FROM payments WHERE project_id IS NULL
            ) loose', [self::NO_PROJECT]);

        foreach (['documents', 'payments'] as $table) {
            $this->db->query("UPDATE {$table} t JOIN projects p ON p.client_id = t.client_id AND p.title = ?
                SET t.project_id = p.id WHERE t.project_id IS NULL", [self::NO_PROJECT]);
        }
    }
}
