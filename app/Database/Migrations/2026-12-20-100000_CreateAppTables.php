<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The application tables, column for column as the original Laravel version
 * created them (64-bit ids, the same enums, decimals and foreign keys), so a
 * database that the Laravel version created can be used as it is.
 *
 * Every table is created only if it does not exist yet: on a converted Laravel
 * database this migration changes nothing.
 */
class CreateAppTables extends Migration
{
    private const ID = ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true];

    public function up(): void
    {
        $fresh = ! $this->db->tableExists('documents');

        // ── templates ──────────────────────────────────────────────
        $this->forge->addField([
            'id'           => self::ID,
            'name'         => $this->string(),
            'slug'         => $this->string(),
            'description'  => ['type' => 'TEXT', 'null' => true],
            'preview_path' => $this->string(null: true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('slug');
        $this->forge->createTable('templates', true);

        // ── organisations ──────────────────────────────────────────
        $this->forge->addField([
            'id'                  => self::ID,
            'name'                => $this->string(),
            'slug'                => $this->string(),
            'email'               => $this->string(),
            'phone'               => $this->string(null: true),
            'address'             => ['type' => 'TEXT', 'null' => true],
            'kra_pin'             => $this->string(null: true),
            'vat_registered'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'default_tax_rate'    => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '16.00'],
            'etims_enabled'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'logo_path'           => $this->string(null: true),
            'currency'            => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'KES'],
            'default_template_id' => $this->fk(null: true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('slug');
        $this->forge->addForeignKey('default_template_id', 'templates', 'id', '', 'SET NULL', 'organisations_default_template_id_foreign');
        $this->forge->createTable('organisations', true);

        // ── users (app columns + the columns Shield needs) ─────────
        // A Laravel database already has `users`; 2026-12-20-100002 converts it.
        $this->forge->addField([
            'id'              => self::ID,
            'organisation_id' => $this->fk(null: true),
            'name'            => $this->string(),
            'role'            => ['type' => 'ENUM', 'constraint' => ['owner', 'member'], 'default' => 'member'],
            'is_super_admin'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'username'        => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'status'          => $this->string(null: true),
            'status_message'  => $this->string(null: true),
            'active'          => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'last_active'     => ['type' => 'DATETIME', 'null' => true],
            ...$this->timestamps(),
            'deleted_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('username');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', '', 'SET NULL', 'users_organisation_id_foreign');
        $this->forge->createTable('users', true);

        // ── clients ────────────────────────────────────────────────
        $this->forge->addField([
            'id'              => self::ID,
            'organisation_id' => $this->fk(),
            'name'            => $this->string(),
            'email'           => $this->string(null: true),
            'phone'           => $this->string(null: true),
            'kra_pin'         => $this->string(null: true),
            'address'         => ['type' => 'TEXT', 'null' => true],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('organisation_id');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', '', 'CASCADE', 'clients_organisation_id_foreign');
        $this->forge->createTable('clients', true);

        // ── projects ───────────────────────────────────────────────
        $this->forge->addField([
            'id'              => self::ID,
            'organisation_id' => $this->fk(),
            'client_id'       => $this->fk(),
            'title'           => $this->string(),
            'description'     => ['type' => 'TEXT', 'null' => true],
            'value'           => ['type' => 'DECIMAL', 'constraint' => '15,2', 'null' => true],
            'status'          => ['type' => 'ENUM', 'constraint' => ['draft', 'quoted', 'active', 'completed', 'cancelled'], 'default' => 'draft'],
            'due_date'        => ['type' => 'DATE', 'null' => true],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['organisation_id', 'status']);
        $this->forge->addKey('client_id');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', '', 'CASCADE', 'projects_organisation_id_foreign');
        $this->forge->addForeignKey('client_id', 'clients', 'id', '', 'CASCADE', 'projects_client_id_foreign');
        $this->forge->createTable('projects', true);

        // ── deliverables ───────────────────────────────────────────
        $this->forge->addField([
            'id'          => self::ID,
            'project_id'  => $this->fk(),
            'name'        => $this->string(),
            'description' => ['type' => 'TEXT', 'null' => true],
            'quantity'    => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '1.00'],
            'unit_price'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
            'tax_rate'    => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('project_id', 'projects', 'id', '', 'CASCADE', 'deliverables_project_id_foreign');
        $this->forge->createTable('deliverables', true);

        // ── costs ──────────────────────────────────────────────────
        $this->forge->addField([
            'id'          => self::ID,
            'project_id'  => $this->fk(),
            'title'       => $this->string(),
            'amount'      => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'incurred_on' => ['type' => 'DATE'],
            'notes'       => ['type' => 'TEXT', 'null' => true],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('project_id', 'projects', 'id', '', 'CASCADE', 'costs_project_id_foreign');
        $this->forge->createTable('costs', true);

        // ── documents (payment_id's foreign key is added below) ────
        $this->forge->addField([
            'id'              => self::ID,
            'organisation_id' => $this->fk(),
            'project_id'      => $this->fk(),
            'payment_id'      => $this->fk(null: true),
            'template_id'     => $this->fk(),
            'type'            => ['type' => 'ENUM', 'constraint' => ['quote', 'invoice', 'receipt', 'delivery_note', 'statement']],
            'number'          => $this->string(),
            'issue_date'      => ['type' => 'DATE'],
            'due_date'        => ['type' => 'DATE', 'null' => true],
            'notes'           => ['type' => 'TEXT', 'null' => true],
            'file_path'       => $this->string(null: true),
            'sent_at'         => ['type' => 'DATETIME', 'null' => true],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('number');
        $this->forge->addKey(['organisation_id', 'type']);
        $this->forge->addKey('project_id');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', '', 'CASCADE', 'documents_organisation_id_foreign');
        $this->forge->addForeignKey('project_id', 'projects', 'id', '', 'CASCADE', 'documents_project_id_foreign');
        $this->forge->addForeignKey('template_id', 'templates', 'id', '', '', 'documents_template_id_foreign');
        $this->forge->createTable('documents', true);

        // ── document_lines ─────────────────────────────────────────
        $this->forge->addField([
            'id'          => self::ID,
            'document_id' => $this->fk(),
            'name'        => $this->string(),
            'description' => ['type' => 'TEXT', 'null' => true],
            'quantity'    => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '1.00'],
            'unit_price'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
            'total_price' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
            'tax_rate'    => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '0.00'],
            'sort_order'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('document_id', 'documents', 'id', '', 'CASCADE', 'document_lines_document_id_foreign');
        $this->forge->createTable('document_lines', true);

        // ── payments (installment_id's foreign key is added below) ─
        $this->forge->addField([
            'id'              => self::ID,
            'organisation_id' => $this->fk(),
            'project_id'      => $this->fk(),
            'document_id'     => $this->fk(null: true),
            'kind'            => ['type' => 'ENUM', 'constraint' => ['deposit', 'part_payment', 'balance', 'installment', 'refund'], 'default' => 'part_payment'],
            'installment_id'  => $this->fk(null: true),
            'amount'          => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'method'          => ['type' => 'ENUM', 'constraint' => ['mpesa', 'cash', 'bank', 'cheque', 'card']],
            'reference'       => $this->string(null: true),
            'paid_on'         => ['type' => 'DATE'],
            'notes'           => ['type' => 'TEXT', 'null' => true],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('organisation_id');
        $this->forge->addKey('project_id');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', '', 'CASCADE', 'payments_organisation_id_foreign');
        $this->forge->addForeignKey('project_id', 'projects', 'id', '', 'CASCADE', 'payments_project_id_foreign');
        $this->forge->addForeignKey('document_id', 'documents', 'id', '', 'SET NULL', 'payments_document_id_foreign');
        $this->forge->createTable('payments', true);

        // ── installments ───────────────────────────────────────────
        $this->forge->addField([
            'id'              => self::ID,
            'organisation_id' => $this->fk(),
            'project_id'      => $this->fk(),
            'document_id'     => $this->fk(null: true),
            'label'           => $this->string(),
            'amount'          => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'due_date'        => ['type' => 'DATE', 'null' => true],
            'status'          => ['type' => 'ENUM', 'constraint' => ['pending', 'partial', 'paid', 'overdue'], 'default' => 'pending'],
            'sort_order'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('organisation_id');
        $this->forge->addKey('project_id');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', '', 'CASCADE', 'installments_organisation_id_foreign');
        $this->forge->addForeignKey('project_id', 'projects', 'id', '', 'CASCADE', 'installments_project_id_foreign');
        $this->forge->addForeignKey('document_id', 'documents', 'id', '', 'SET NULL', 'installments_document_id_foreign');
        $this->forge->createTable('installments', true);

        // ── project_files ──────────────────────────────────────────
        $this->forge->addField([
            'id'              => self::ID,
            'organisation_id' => $this->fk(),
            'project_id'      => $this->fk(),
            'uploaded_by'     => $this->fk(null: true),
            'category'        => ['type' => 'ENUM', 'constraint' => ['contract', 'brief', 'reference', 'signed', 'other'], 'default' => 'other'],
            'original_name'   => $this->string(),
            'path'            => $this->string(),
            'mime'            => $this->string(null: true),
            'size'            => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('organisation_id');
        $this->forge->addKey('project_id');
        $this->forge->addForeignKey('organisation_id', 'organisations', 'id', '', 'CASCADE', 'project_files_organisation_id_foreign');
        $this->forge->addForeignKey('project_id', 'projects', 'id', '', 'CASCADE', 'project_files_project_id_foreign');
        $this->forge->addForeignKey('uploaded_by', 'users', 'id', '', 'SET NULL', 'project_files_uploaded_by_foreign');
        $this->forge->createTable('project_files', true);

        // The two foreign keys that point "forward" (Laravel added them later).
        if ($fresh) {
            $this->db->query('ALTER TABLE documents ADD CONSTRAINT documents_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE SET NULL');
            $this->db->query('ALTER TABLE payments ADD CONSTRAINT payments_installment_id_foreign FOREIGN KEY (installment_id) REFERENCES installments (id) ON DELETE SET NULL');
        }
    }

    public function down(): void
    {
        // A database converted from the Laravel version still has Laravel's
        // `migrations` table. Its tables predate this migration and hold real
        // data, so rolling back must not drop them.
        if ($this->db->tableExists('migrations')) {
            return;
        }

        $this->db->disableForeignKeyChecks();

        foreach (['project_files', 'installments', 'payments', 'document_lines', 'documents', 'costs', 'deliverables', 'projects', 'clients', 'users', 'organisations', 'templates'] as $table) {
            $this->forge->dropTable($table, true);
        }

        $this->db->enableForeignKeyChecks();
    }

    /**
     * @return array<string, mixed>
     */
    private function string(bool $null = false): array
    {
        return ['type' => 'VARCHAR', 'constraint' => 255, 'null' => $null];
    }

    /**
     * @return array<string, mixed>
     */
    private function fk(bool $null = false): array
    {
        return ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => $null];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function timestamps(): array
    {
        return [
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ];
    }
}
