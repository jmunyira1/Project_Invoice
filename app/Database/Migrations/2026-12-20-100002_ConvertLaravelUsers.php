<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Converts the `users` table of a database that the Laravel version created
 * so that Shield can use it. On a fresh install there is nothing to convert.
 *
 * - adds the columns Shield needs (username, status, active, ...)
 * - copies every user's email and bcrypt password hash into Shield's
 *   auth_identities (Shield verifies with password_verify(), so everyone
 *   keeps their current password)
 * - activates the existing users
 * - renames users.email / users.password to legacy_email / legacy_password,
 *   kept (nullable) only so that a rollback can restore the Laravel shape
 *
 * Rolling back copies the current emails and password hashes back from
 * auth_identities first, so changes made since the conversion are kept.
 */
class ConvertLaravelUsers extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('password', 'users')) {
            return;
        }

        $columns = [
            'username'       => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'status'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status_message' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'active'         => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'last_active'    => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'     => ['type' => 'DATETIME', 'null' => true],
        ];
        $missing = array_filter($columns, fn (string $name): bool => ! $this->db->fieldExists($name, 'users'), ARRAY_FILTER_USE_KEY);

        if ($missing !== []) {
            $this->forge->addColumn('users', $missing);
        }
        if (isset($missing['username'])) {
            $this->db->query('ALTER TABLE users ADD UNIQUE KEY users_username_unique (username)');
        }

        $this->db->query(
            "INSERT INTO auth_identities (user_id, type, secret, secret2, force_reset, created_at, updated_at)
             SELECT u.id, 'email_password', u.email, u.password, 0, NOW(), NOW()
             FROM users u
             WHERE NOT EXISTS (
                 SELECT 1 FROM auth_identities i WHERE i.user_id = u.id AND i.type = 'email_password'
             )"
        );

        $this->db->query('UPDATE users SET active = 1');

        $this->db->query(
            'ALTER TABLE users
                CHANGE email legacy_email VARCHAR(255) NULL,
                CHANGE password legacy_password VARCHAR(255) NULL'
        );
    }

    public function down(): void
    {
        if (! $this->db->fieldExists('legacy_email', 'users')) {
            return;
        }

        $this->db->query(
            "UPDATE users u
             JOIN auth_identities i ON i.user_id = u.id AND i.type = 'email_password'
             SET u.legacy_email = i.secret, u.legacy_password = i.secret2"
        );

        $this->db->query(
            'ALTER TABLE users
                CHANGE legacy_email email VARCHAR(255) NOT NULL,
                CHANGE legacy_password password VARCHAR(255) NOT NULL'
        );

        $this->forge->dropColumn('users', ['username', 'status', 'status_message', 'active', 'last_active', 'deleted_at']);
    }
}
