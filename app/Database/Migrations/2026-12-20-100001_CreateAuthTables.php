<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Shield's tables, as in Shield's own CreateAuthTables migration, but with
 * 64-bit user ids: `users.id` is BIGINT UNSIGNED (the schema the Laravel
 * version created), and MySQL refuses foreign keys between different types.
 *
 * Shield's migration is not run (it would try to create `users` itself), so
 * migrate with `php spark migrate`, not `--all`.
 */
class CreateAuthTables extends Migration
{
    private const ID      = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true];
    private const USER_ID = ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true];

    public function up(): void
    {
        // Passwords (email_password), access tokens, magic links ...
        $this->forge->addField([
            'id'           => self::ID,
            'user_id'      => self::USER_ID,
            'type'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'secret'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'secret2'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'expires'      => ['type' => 'DATETIME', 'null' => true],
            'extra'        => ['type' => 'TEXT', 'null' => true],
            'force_reset'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'last_used_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['type', 'secret']);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('auth_identities', true);

        // Login attempts (kept when a user is deleted, for audits).
        foreach (['auth_logins', 'auth_token_logins'] as $table) {
            $this->forge->addField([
                'id'         => self::ID,
                'ip_address' => ['type' => 'VARCHAR', 'constraint' => 255],
                'user_agent' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'id_type'    => ['type' => 'VARCHAR', 'constraint' => 255],
                'identifier' => ['type' => 'VARCHAR', 'constraint' => 255],
                'user_id'    => [...self::USER_ID, 'null' => true],
                'date'       => ['type' => 'DATETIME'],
                'success'    => ['type' => 'TINYINT', 'constraint' => 1],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['id_type', 'identifier']);
            $this->forge->addKey('user_id');
            $this->forge->createTable($table, true);
        }

        // "Remember me" tokens.
        $this->forge->addField([
            'id'              => self::ID,
            'selector'        => ['type' => 'VARCHAR', 'constraint' => 255],
            'hashedValidator' => ['type' => 'VARCHAR', 'constraint' => 255],
            'user_id'         => self::USER_ID,
            'expires'         => ['type' => 'DATETIME'],
            'created_at'      => ['type' => 'DATETIME', 'null' => false],
            'updated_at'      => ['type' => 'DATETIME', 'null' => false],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('selector');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('auth_remember_tokens', true);

        // Shield groups and permissions (this app uses users.role instead,
        // but Shield reads these tables).
        foreach (['auth_groups_users' => 'group', 'auth_permissions_users' => 'permission'] as $table => $column) {
            $this->forge->addField([
                'id'         => self::ID,
                'user_id'    => self::USER_ID,
                $column      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                'created_at' => ['type' => 'DATETIME', 'null' => false],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
            $this->forge->createTable($table, true);
        }
    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        foreach (['auth_logins', 'auth_token_logins', 'auth_remember_tokens', 'auth_identities', 'auth_groups_users', 'auth_permissions_users'] as $table) {
            $this->forge->dropTable($table, true);
        }

        $this->db->enableForeignKeyChecks();
    }
}
