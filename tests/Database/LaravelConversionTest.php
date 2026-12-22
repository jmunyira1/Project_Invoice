<?php

namespace Tests\Database;

use App\Models\DocumentModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * `php spark migrate` turns a database of the original Laravel version into
 * one this version can use, and rolling back turns it into a Laravel one
 * again. Neither loses anything.
 *
 * laravel-schema.sql is the structure that Laravel's migrations created.
 *
 * @internal
 */
final class LaravelConversionTest extends CIUnitTestCase
{
    private const PASSWORD = 'the password from Laravel';

    /**
     * @var BaseConnection
     */
    protected $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = db_connect();
        $this->dropEverything();

        $this->db->disableForeignKeyChecks(); // the tables are in alphabetical order
        foreach (array_filter(array_map(trim(...), explode(";\n", file_get_contents(SUPPORTPATH . 'laravel-schema.sql')))) as $sql) {
            $this->db->query($sql);
        }
        $this->db->enableForeignKeyChecks();

        $now = date('Y-m-d H:i:s');
        $this->db->table('migrations')->insert(['migration' => '0001_01_01_000000_create_users_table', 'batch' => 1]);
        $this->db->table('templates')->insert(['id' => 1, 'name' => 'Classic', 'slug' => 'template-001']);
        $this->db->table('organisations')->insert(['id' => 1, 'name' => 'Old Org', 'slug' => 'old-org', 'email' => 'org@example.com', 'default_template_id' => 1]);
        $this->db->table('organisations')->insert(['id' => 2, 'name' => 'Second Org', 'slug' => 'second-org', 'email' => 'org2@example.com', 'default_template_id' => 1]);
        $this->db->table('users')->insert([
            'id'         => 7, 'organisation_id' => 1, 'name' => 'Jane', 'email' => 'jane@example.com', 'role' => 'owner',
            'password'   => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]), // what Laravel's Hash::make() does
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->table('clients')->insert(['id' => 1, 'organisation_id' => 1, 'name' => 'Old client']);
        $this->db->table('projects')->insert(['id' => 1, 'organisation_id' => 1, 'client_id' => 1, 'title' => 'Old project', 'status' => 'active']);
        $this->db->table('documents')->insert(['id' => 1, 'organisation_id' => 1, 'project_id' => 1, 'template_id' => 1, 'type' => 'invoice', 'number' => 'INV-2612-001', 'issue_date' => '2026-12-05', 'sent_at' => $now, 'created_at' => $now]);
        $this->db->table('document_lines')->insert(['document_id' => 1, 'name' => 'Design', 'quantity' => 1, 'unit_price' => 1000, 'total_price' => 1000, 'tax_rate' => 16]);
        $this->db->table('payments')->insert(['organisation_id' => 1, 'project_id' => 1, 'document_id' => 1, 'amount' => 160, 'method' => 'mpesa', 'paid_on' => '2026-12-08']);
    }

    protected function tearDown(): void
    {
        // Leave the other tests the normal, empty database.
        $this->dropEverything();
        $this->migrate();

        parent::tearDown();
    }

    public function testConvertingAndRollingBack(): void
    {
        $this->migrate();

        // Everyone logs in with the password they had.
        $user = model(UserModel::class)->findByCredentials(['email' => 'jane@example.com']);
        $this->assertSame([7, 'Jane', 'owner', 1], [$user->id, $user->name, $user->role, $user->organisation_id]);
        $this->assertTrue($user->active);
        $this->assertTrue(auth()->check(['email' => 'jane@example.com', 'password' => self::PASSWORD])->isOK());

        // The business data is untouched, and reads the same.
        $document = model(DocumentModel::class)->find(1);
        $this->assertSame([1160.0, 1000.0, 'Sent'], [$document->total, $document->balance, $document->status_label]);
        $this->assertSame('Old client', $document->project->client->name);

        // Another organisation can now use the same invoice number.
        $this->db->table('clients')->insert(['id' => 2, 'organisation_id' => 2, 'name' => 'Client']);
        $this->db->table('projects')->insert(['id' => 2, 'organisation_id' => 2, 'client_id' => 2, 'title' => 'Project']);
        $this->db->table('documents')->insert(['id' => 2, 'organisation_id' => 2, 'project_id' => 2, 'template_id' => 1, 'type' => 'invoice', 'number' => 'INV-2612-001', 'issue_date' => '2026-12-05']);
        $this->db->table('documents')->delete(['id' => 2]);

        // Running it again changes nothing.
        $this->migrate();
        $this->assertSame(1, $this->db->table('auth_identities')->countAllResults());

        // Back to Laravel, with a password that was changed in the meantime.
        $user->fill(['password' => 'changed since then']);
        model(UserModel::class)->save($user);
        service('migrations', null, null, false)->setNamespace('App')->regress(0);
        $this->db->resetDataCache();

        $row = $this->db->table('users')->where('id', 7)->get()->getRow();
        $this->assertSame('jane@example.com', $row->email);
        $this->assertTrue(password_verify('changed since then', $row->password));
        $this->assertFalse($this->db->tableExists('auth_identities', false));
        foreach (['clients', 'projects', 'documents', 'document_lines', 'payments'] as $table) {
            $this->assertGreaterThan(0, $this->db->table($table)->countAllResults(), "{$table} kept its data");
        }
    }

    private function migrate(): void
    {
        $this->db->resetDataCache();
        service('migrations', null, null, false)->setNamespace('App')->latest();
        $this->db->resetDataCache();
    }

    private function dropEverything(): void
    {
        $this->db->disableForeignKeyChecks();
        foreach ($this->db->query('SHOW TABLES')->getResultArray() as $row) {
            $this->db->query('DROP TABLE `' . reset($row) . '`');
        }
        $this->db->enableForeignKeyChecks();
        $this->db->resetDataCache();
    }
}
