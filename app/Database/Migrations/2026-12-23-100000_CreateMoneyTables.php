<?php

namespace App\Database\Migrations;

use App\Libraries\OrganisationDefaults;
use CodeIgniter\Database\Migration;

/**
 * The business's own money: accounts and what moves between them, suppliers,
 * and expenses. The table `costs` (a project's internal costs) becomes
 * `expenses`, which need not belong to a project.
 *
 * Money records are never deleted: a mistake is cancelled (voided_at) and then
 * left out of every figure.
 *
 * Rolling back turns expenses into project costs again. What the earlier
 * version has no place for (accounts, suppliers, expenses without a project)
 * is lost.
 */
class CreateMoneyTables extends Migration
{
    private const OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    public function up(): void
    {
        $this->db->query('CREATE TABLE accounts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(100) NOT NULL,
            type ENUM("mpesa", "bank", "cash", "other") NOT NULL DEFAULT "bank",
            opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0,
            opened_on DATE NOT NULL,
            pay_to TEXT NULL,
            checked_on DATE NULL,
            closed_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY accounts_organisation_id_index (organisation_id),
            CONSTRAINT accounts_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
        ) ' . self::OPTIONS);

        $this->db->query('CREATE TABLE suppliers (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(150) NOT NULL,
            type ENUM("supplier", "freelancer") NOT NULL DEFAULT "supplier",
            phone VARCHAR(50) NULL,
            email VARCHAR(255) NULL,
            kra_pin VARCHAR(20) NULL,
            pay_to TEXT NULL,
            notes TEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY suppliers_organisation_name_unique (organisation_id, name),
            CONSTRAINT suppliers_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
        ) ' . self::OPTIONS);

        // is_direct: a cost of the work sold, not of running the business.
        // code: a category the app itself refers to.
        $this->db->query('CREATE TABLE expense_categories (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(100) NOT NULL,
            is_direct TINYINT(1) NOT NULL DEFAULT 0,
            code VARCHAR(20) NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY expense_categories_organisation_name_unique (organisation_id, name),
            CONSTRAINT expense_categories_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
        ) ' . self::OPTIONS);

        // An expense that comes back every month or year: it adds an unpaid
        // expense each time it is due.
        $this->db->query('CREATE TABLE repeat_expenses (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            supplier_id BIGINT UNSIGNED NULL,
            category_id BIGINT UNSIGNED NULL,
            title VARCHAR(255) NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            foreign_currency CHAR(3) NULL,
            foreign_amount DECIMAL(15,2) NULL,
            period ENUM("month", "quarter", "half_year", "year") NOT NULL DEFAULT "month",
            next_on DATE NOT NULL,
            anchor_day TINYINT UNSIGNED NOT NULL,
            stopped_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY repeat_expenses_next_index (organisation_id, next_on),
            CONSTRAINT repeat_expenses_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
            CONSTRAINT repeat_expenses_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE SET NULL,
            CONSTRAINT repeat_expenses_category_id_foreign FOREIGN KEY (category_id) REFERENCES expense_categories (id) ON DELETE SET NULL
        ) ' . self::OPTIONS);

        // ── costs become expenses ──────────────────────────────────
        $this->db->query('RENAME TABLE costs TO expenses');
        $this->db->query('ALTER TABLE expenses
            ADD organisation_id BIGINT UNSIGNED NULL AFTER id,
            MODIFY project_id BIGINT UNSIGNED NULL,
            ADD document_id BIGINT UNSIGNED NULL AFTER project_id,
            ADD supplier_id BIGINT UNSIGNED NULL AFTER document_id,
            ADD category_id BIGINT UNSIGNED NULL AFTER supplier_id,
            ADD repeat_expense_id BIGINT UNSIGNED NULL AFTER category_id,
            ADD tax_amount DECIMAL(15,2) NULL AFTER amount,
            ADD foreign_currency CHAR(3) NULL AFTER tax_amount,
            ADD foreign_amount DECIMAL(15,2) NULL AFTER foreign_currency,
            ADD due_on DATE NULL AFTER incurred_on,
            ADD reference VARCHAR(100) NULL AFTER due_on,
            ADD etims_number VARCHAR(100) NULL AFTER reference,
            ADD receipt_path VARCHAR(255) NULL AFTER etims_number,
            ADD receipt_name VARCHAR(255) NULL AFTER receipt_path,
            ADD voided_at DATETIME NULL,
            ADD void_reason VARCHAR(255) NULL');
        $this->db->query('UPDATE expenses e JOIN projects p ON p.id = e.project_id SET e.organisation_id = p.organisation_id');
        $this->db->query('ALTER TABLE expenses
            MODIFY organisation_id BIGINT UNSIGNED NOT NULL,
            ADD KEY expenses_incurred_index (organisation_id, incurred_on),
            ADD CONSTRAINT expenses_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
            ADD CONSTRAINT expenses_document_id_foreign FOREIGN KEY (document_id) REFERENCES documents (id) ON DELETE SET NULL,
            ADD CONSTRAINT expenses_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE SET NULL,
            ADD CONSTRAINT expenses_category_id_foreign FOREIGN KEY (category_id) REFERENCES expense_categories (id) ON DELETE SET NULL,
            ADD CONSTRAINT expenses_repeat_expense_id_foreign FOREIGN KEY (repeat_expense_id) REFERENCES repeat_expenses (id) ON DELETE SET NULL');

        // Money paid for an expense: at once, later, or in parts.
        // withheld: tax kept back from a freelancer, to be passed on to KRA.
        $this->db->query('CREATE TABLE expense_payments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            expense_id BIGINT UNSIGNED NOT NULL,
            account_id BIGINT UNSIGNED NULL,
            amount DECIMAL(15,2) NOT NULL,
            withheld DECIMAL(15,2) NOT NULL DEFAULT 0,
            fee DECIMAL(15,2) NOT NULL DEFAULT 0,
            reference VARCHAR(100) NULL,
            paid_on DATE NOT NULL,
            voided_at DATETIME NULL,
            void_reason VARCHAR(255) NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY expense_payments_paid_index (organisation_id, paid_on),
            CONSTRAINT expense_payments_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
            CONSTRAINT expense_payments_expense_id_foreign FOREIGN KEY (expense_id) REFERENCES expenses (id) ON DELETE CASCADE,
            CONSTRAINT expense_payments_account_id_foreign FOREIGN KEY (account_id) REFERENCES accounts (id)
        ) ' . self::OPTIONS);
        // Costs recorded so far count as paid, from no account in particular.
        $this->db->query('INSERT INTO expense_payments (organisation_id, expense_id, amount, paid_on, created_at, updated_at)
            SELECT organisation_id, id, amount, incurred_on, created_at, updated_at FROM expenses WHERE amount > 0');

        // Money that moves without being a client's payment or an expense:
        // between accounts, in from the owner or a lender, out to them or KRA.
        $this->db->query('CREATE TABLE account_moves (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            organisation_id BIGINT UNSIGNED NOT NULL,
            type ENUM("transfer", "owner_in", "owner_out", "other_in", "loan_in", "loan_out", "tax", "tax_withheld", "correction") NOT NULL,
            from_account_id BIGINT UNSIGNED NULL,
            to_account_id BIGINT UNSIGNED NULL,
            amount DECIMAL(15,2) NOT NULL,
            fee DECIMAL(15,2) NOT NULL DEFAULT 0,
            moved_on DATE NOT NULL,
            reference VARCHAR(100) NULL,
            description VARCHAR(255) NULL,
            voided_at DATETIME NULL,
            void_reason VARCHAR(255) NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY account_moves_moved_index (organisation_id, moved_on),
            CONSTRAINT account_moves_organisation_id_foreign FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
            CONSTRAINT account_moves_from_account_id_foreign FOREIGN KEY (from_account_id) REFERENCES accounts (id),
            CONSTRAINT account_moves_to_account_id_foreign FOREIGN KEY (to_account_id) REFERENCES accounts (id)
        ) ' . self::OPTIONS);

        $this->db->query('ALTER TABLE organisations ADD money_since DATE NULL');
        $this->db->resetDataCache();

        foreach ($this->db->table('organisations')->select('id')->get()->getResult() as $organisation) {
            OrganisationDefaults::create((int) $organisation->id);
        }
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE organisations DROP COLUMN money_since');
        $this->db->query('DROP TABLE account_moves');
        $this->db->query('DROP TABLE expense_payments');

        $this->db->query('DELETE FROM expenses WHERE project_id IS NULL OR voided_at IS NOT NULL');
        $this->db->query('ALTER TABLE expenses
            DROP FOREIGN KEY expenses_organisation_id_foreign,
            DROP FOREIGN KEY expenses_document_id_foreign,
            DROP FOREIGN KEY expenses_supplier_id_foreign,
            DROP FOREIGN KEY expenses_category_id_foreign,
            DROP FOREIGN KEY expenses_repeat_expense_id_foreign');
        $this->db->query('ALTER TABLE expenses
            DROP KEY expenses_incurred_index,
            DROP COLUMN organisation_id, DROP COLUMN document_id, DROP COLUMN supplier_id, DROP COLUMN category_id,
            DROP COLUMN repeat_expense_id, DROP COLUMN tax_amount, DROP COLUMN foreign_currency, DROP COLUMN foreign_amount,
            DROP COLUMN due_on, DROP COLUMN reference, DROP COLUMN etims_number, DROP COLUMN receipt_path,
            DROP COLUMN receipt_name, DROP COLUMN voided_at, DROP COLUMN void_reason,
            MODIFY project_id BIGINT UNSIGNED NOT NULL');
        $this->db->query('RENAME TABLE expenses TO costs');

        foreach (['repeat_expenses', 'expense_categories', 'suppliers', 'accounts'] as $table) {
            $this->db->query("DROP TABLE {$table}");
        }
        $this->db->resetDataCache();
    }
}
