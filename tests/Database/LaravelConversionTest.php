<?php

namespace Tests\Database;

use App\Libraries\Settlement;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\AppTestCase;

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
        $this->db->query(AppTestCase::SQL_MODE);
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
        $this->db->table('costs')->insert(['id' => 1, 'project_id' => 1, 'title' => 'Stock photos', 'amount' => 300, 'incurred_on' => '2026-12-06']);
        $this->oldDocument(1, 1, 'INV-2612-001', 1000, 16, $now);
        $this->oldPayment(1, 1, 1, 160, '2026-12-08');
    }

    private function oldDocument(int $id, int $projectId, string $number, float $net, float $taxRate, ?string $sentAt, string $type = 'invoice'): void
    {
        $this->db->table('documents')->insert(['id' => $id, 'organisation_id' => 1, 'project_id' => $projectId, 'template_id' => 1, 'type' => $type, 'number' => $number, 'issue_date' => '2026-12-05', 'sent_at' => $sentAt, 'created_at' => date('Y-m-d H:i:s')]);
        $this->db->table('document_lines')->insert(['document_id' => $id, 'name' => 'Design', 'quantity' => 1, 'unit_price' => $net, 'total_price' => $net, 'tax_rate' => $taxRate]);
    }

    private function oldPayment(int $id, int $projectId, ?int $documentId, float $amount, string $paidOn, string $kind = 'part_payment'): void
    {
        $this->db->table('payments')->insert(['id' => $id, 'organisation_id' => 1, 'project_id' => $projectId, 'document_id' => $documentId, 'amount' => $amount, 'kind' => $kind, 'method' => 'mpesa', 'paid_on' => $paidOn]);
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
        $this->assertSame([1160.0, 1000.0, 'Part paid'], [$document->total, $document->balance, $document->status_label]);
        $this->assertSame(['Old client', 'Old client'], [$document->client->name, $document->project->client->name]);

        // A project's cost is now an expense that was paid.
        $expense = model(ExpenseModel::class)->find(1);
        $this->assertSame(['Stock photos', 300.0, 0.0, 1, 1], [$expense->title, $expense->amount, $expense->balance, $expense->organisation_id, $expense->project_id]);
        $this->assertSame(300.0, model(ProjectModel::class)->find(1)->total_costs);

        // Both organisations can keep their books.
        $this->assertSame(6, $this->db->table('accounts')->countAllResults());
        $this->assertGreaterThan(10, $this->db->table('expense_categories')->where('organisation_id', 2)->countAllResults());

        // Another organisation can now use the same invoice number.
        $this->db->table('clients')->insert(['id' => 2, 'organisation_id' => 2, 'name' => 'Client']);
        $this->db->table('projects')->insert(['id' => 2, 'organisation_id' => 2, 'client_id' => 2, 'title' => 'Project']);
        $this->db->table('documents')->insert(['id' => 2, 'organisation_id' => 2, 'client_id' => 2, 'project_id' => 2, 'template_id' => 1, 'type' => 'invoice', 'number' => 'INV-2612-001', 'issue_date' => '2026-12-05']);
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
        foreach (['clients', 'projects', 'documents', 'document_lines', 'payments', 'costs'] as $table) {
            $this->assertGreaterThan(0, $this->db->table($table)->countAllResults(), "{$table} kept its data");
        }
        $this->assertSame('1', (string) $this->db->table('payments')->where('id', 1)->get()->getRow()->document_id);
        $this->assertSame(['1', '300.00'], array_values($this->db->table('costs')->select('project_id, amount')->get()->getRowArray()));
        $this->assertTablesAreLaravels();
    }

    /**
     * The earlier version counted some payments wrongly. Converting works out
     * what they really paid.
     */
    public function testOldPaymentsPayTheRightInvoices(): void
    {
        $now = date('Y-m-d H:i:s');

        // Invoice 1 (1,160): 160 for it, 100 without saying what for, 50 given back.
        $this->oldPayment(2, 1, null, 100, '2026-12-09');
        $this->oldPayment(3, 1, 1, 50, '2026-12-10', 'refund');

        // Invoice 12 (500) was paid 700.
        $this->db->table('projects')->insert(['id' => 2, 'organisation_id' => 1, 'client_id' => 1, 'title' => 'Paid too much']);
        $this->oldDocument(12, 2, 'INV-2612-002', 500, 0, $now);
        $this->oldPayment(4, 2, 12, 700, '2026-12-10');

        // Paid on a quote, and invoiced after that. The invoice was not marked
        // as sent, but a payment was recorded for it.
        $this->db->table('projects')->insert(['id' => 3, 'organisation_id' => 1, 'client_id' => 1, 'title' => 'Quoted']);
        $this->oldDocument(13, 3, 'QT-2612-001', 1000, 0, $now, 'quote');
        $this->oldDocument(14, 3, 'INV-2612-003', 1000, 0, null);
        $this->oldPayment(5, 3, 13, 400, '2026-12-10');
        $this->oldPayment(6, 3, 14, 100, '2026-12-11');

        $this->migrate();

        $documents = model(DocumentModel::class);
        $this->assertSame([210.0, 950.0], [$documents->find(1)->total_paid, $documents->find(1)->balance]);
        $this->assertSame([500.0, 'Paid'], [$documents->find(12)->total_paid, $documents->find(12)->status_label]);
        $this->assertSame([500.0, 'Part paid'], [$documents->find(14)->total_paid, $documents->find(14)->status_label]);
        $this->assertSame('Waiting for answer', $documents->find(13)->status_label);

        // What was left of the 700 is the client's credit.
        $this->assertSame([1 => 200.0], Settlement::creditByClient(1));
        $this->assertSame(1, model(PaymentModel::class)->find(3)->refund_of);
        $this->assertSame([210.0, 700.0, 500.0], array_map(static fn (int $id): float => model(ProjectModel::class)->find($id)->total_paid, [1, 2, 3]));

        // Going back: every payment has the document it was recorded for.
        service('migrations', null, null, false)->setNamespace('App')->regress(0);
        $this->db->resetDataCache();
        $rows = $this->db->table('payments')->select('id, document_id, amount')->orderBy('id')->get()->getResultArray();
        $this->assertEquals([1 => 1, 2 => 1, 3 => 1, 4 => 12, 5 => 13, 6 => 14], array_column($rows, 'document_id', 'id'));
        $this->assertEquals([160, 100, 50, 700, 400, 100], array_column($rows, 'amount'));
    }

    /**
     * What this version made without a project gets one when going back.
     */
    public function testSalesWithoutAProjectSurviveGoingBack(): void
    {
        $this->migrate();
        $this->db->table('documents')->insert(['id' => 20, 'organisation_id' => 1, 'client_id' => 1, 'template_id' => 1, 'type' => 'invoice', 'number' => 'INV-2612-009', 'issue_date' => '2026-12-20']);
        $this->db->table('payments')->insert(['id' => 20, 'organisation_id' => 1, 'client_id' => 1, 'amount' => 75, 'kind' => 'full', 'method' => 'cash', 'paid_on' => '2026-12-21']);
        $this->db->table('payments')->insert(['id' => 21, 'organisation_id' => 1, 'client_id' => 1, 'amount' => 75, 'kind' => 'full', 'method' => 'cash', 'paid_on' => '2026-12-21', 'voided_at' => '2026-12-21 10:00:00']);
        $this->db->table('payment_allocations')->insert(['payment_id' => 20, 'document_id' => 20, 'amount' => 75]);

        service('migrations', null, null, false)->setNamespace('App')->regress(0);
        $this->db->resetDataCache();

        $project = $this->db->table('projects')->where('title', 'Sales without a project')->get()->getRow();
        $this->assertEquals([$project->id, 1], [$this->db->table('documents')->where('id', 20)->get()->getRow()->project_id, $project->client_id]);
        $payment = $this->db->table('payments')->where('id', 20)->get()->getRow();
        $this->assertEquals([$project->id, 20, 'balance'], [$payment->project_id, $payment->document_id, $payment->kind]);
        $this->assertSame(0, $this->db->table('payments')->where('id', 21)->countAllResults(), 'A cancelled payment must not count again.');
    }

    /**
     * Every column, key and constraint is as in laravel-schema.sql, and there
     * are no others. (Only a user's email and password come back wider.)
     */
    private function assertTablesAreLaravels(): void
    {
        $lines = static function (string $sql): array {
            $sql   = preg_replace(['/ AUTO_INCREMENT=\d+/', '/`(email|password)` varchar\(255\)/'], ['', '`$1` varchar(191)'], $sql);
            $lines = array_map(static fn (string $line): string => rtrim(trim($line), ',;'), explode("\n", $sql));
            sort($lines); // the order of the columns does not matter

            return $lines;
        };

        preg_match_all('/^CREATE TABLE `(\w+)`.*?;$/ms', file_get_contents(SUPPORTPATH . 'laravel-schema.sql'), $tables);
        $this->assertNotEmpty($tables[0]);

        foreach ($tables[0] as $i => $sql) {
            $now = array_values($this->db->query("SHOW CREATE TABLE `{$tables[1][$i]}`")->getRowArray())[1];
            $this->assertSame($lines($sql), $lines($now), $tables[1][$i]);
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
