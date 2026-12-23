<?php

namespace Tests\Support;

use App\Entities\Account;
use App\Entities\Client;
use App\Entities\Document;
use App\Entities\Expense;
use App\Entities\Organisation;
use App\Entities\Payment;
use App\Entities\Project;
use App\Entities\User;
use App\Libraries\Settlement;
use App\Models\AccountModel;
use App\Models\ClientModel;
use App\Models\DeliverableModel;
use App\Models\DocumentLineModel;
use App\Models\DocumentModel;
use App\Models\ExpenseCategoryModel;
use App\Models\ExpenseModel;
use App\Models\ExpensePaymentModel;
use App\Models\OrganisationModel;
use App\Models\ProjectModel;
use App\Models\TemplateModel;
use App\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;

/**
 * Base for tests that use the app: a migrated test database, helpers to make
 * records, and helpers to send requests the way the browser does.
 *
 * Each test runs in a database transaction that is rolled back afterwards.
 */
abstract class AppTestCase extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    /**
     * As strict as MySQL 8, which a live server may use. XAMPP is not.
     */
    public const SQL_MODE = "SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'";

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private static int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Hashing is slow on purpose; the tests need not be.
        config('Auth')->hashCost = 4;
        service('routes')->loadRoutes(); // for code that makes links and is called without a request
        $this->db->query(self::SQL_MODE);
        $this->db->transBegin();
    }

    protected function tearDown(): void
    {
        while ($this->db->transRollback()) {
            // Also undoes transactions that a failed request left open.
        }

        parent::tearDown();
        $this->resetServices();
    }

    // ── Records ────────────────────────────────────────────────────

    protected function makeOrganisation(array $attributes = []): Organisation
    {
        $templates = model(TemplateModel::class);
        $template  = $templates->where('slug', 'template-001')->first()
            ?? $templates->find($templates->insert(['name' => 'Classic', 'slug' => 'template-001']));

        $n             = ++self::$sequence;
        $organisations = model(OrganisationModel::class);

        return $organisations->find($organisations->insert($attributes + [
            'name'                => "Organisation {$n}",
            'slug'                => "organisation-{$n}",
            'email'               => "org{$n}@example.com",
            'currency'            => 'KES',
            'vat_registered'      => false,
            'default_tax_rate'    => 16,
            'default_template_id' => $template->id,
        ]));
    }

    protected function makeUser(?Organisation $org, array $attributes = [], string $password = 'correct horse battery'): User
    {
        $n     = ++self::$sequence;
        $users = model(UserModel::class);
        $users->save(new User($attributes + [
            'organisation_id' => $org?->id,
            'name'            => "User {$n}",
            'email'           => "user{$n}@example.com",
            'password'        => $password,
            'role'            => 'member',
            'is_super_admin'  => false,
            'active'          => true,
        ]));

        return $users->findById($users->getInsertID());
    }

    protected function makeOwner(?Organisation $org = null, array $attributes = []): User
    {
        return $this->makeUser($org ?? $this->makeOrganisation(), $attributes + ['role' => 'owner']);
    }

    protected function makeClient(Organisation $org, array $attributes = []): Client
    {
        $clients = model(ClientModel::class);

        return $clients->find($clients->insert($attributes + [
            'organisation_id' => $org->id,
            'name'            => 'Acme Ltd',
        ]));
    }

    protected function makeProject(Organisation $org, array $attributes = [], ?Client $client = null): Project
    {
        $projects = model(ProjectModel::class);

        return $projects->find($projects->insert($attributes + [
            'organisation_id' => $org->id,
            'client_id'       => ($client ?? $this->makeClient($org))->id,
            'title'           => 'Website',
            'status'          => 'active',
        ]));
    }

    protected function addDeliverable(Project $project, float $unitPrice, float $quantity = 1, ?float $taxRate = null): int
    {
        return model(DeliverableModel::class)->insert([
            'project_id' => $project->id,
            'name'       => 'Design',
            'quantity'   => $quantity,
            'unit_price' => $unitPrice,
            'tax_rate'   => $taxRate,
        ]);
    }

    /**
     * A document with one line, for a project or for a client without one.
     */
    protected function makeDocument(Client|Project $for, float $net, float $taxRate = 0, array $attributes = []): Document
    {
        $documents = model(DocumentModel::class);
        $id        = $documents->insert($attributes + [
            'organisation_id' => $for->organisation_id,
            'client_id'       => $for instanceof Project ? $for->client_id : $for->id,
            'project_id'      => $for instanceof Project ? $for->id : null,
            'template_id'     => model(OrganisationModel::class)->find($for->organisation_id)->default_template_id,
            'type'            => 'invoice',
            'number'          => 'TEST-' . ++self::$sequence,
            'issue_date'      => date('Y-m-d'),
        ]);
        model(DocumentLineModel::class)->insert([
            'document_id' => $id,
            'name'        => 'Design',
            'quantity'    => 1,
            'unit_price'  => $net,
            'total_price' => $net,
            'tax_rate'    => $taxRate,
        ]);

        return $documents->find($id);
    }

    /**
     * An invoice the client has.
     */
    protected function makeInvoice(Client|Project $for, float $net, float $taxRate = 0, array $attributes = []): Document
    {
        return $this->makeDocument($for, $net, $taxRate, $attributes + ['sent_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Money received from a client: for an invoice, a project, or neither.
     */
    protected function pay(Client|Document|Project $for, float $amount, array $attributes = []): Payment
    {
        return (new Settlement())->receive($attributes + [
            'organisation_id' => $for->organisation_id,
            'client_id'       => $for instanceof Client ? $for->id : $for->client_id,
            'project_id'      => $for instanceof Project ? $for->id : ($for instanceof Document ? $for->project_id : null),
            'account_id'      => $this->accountOf($for->organisation_id)->id,
            'amount'          => $amount,
            'method'          => 'mpesa',
            'paid_on'         => date('Y-m-d'),
        ], $for instanceof Document ? $for : null);
    }

    /**
     * One of the accounts that every organisation starts with.
     */
    protected function accountOf(int $organisationId, string $type = 'mpesa'): Account
    {
        return model(AccountModel::class)->where('organisation_id', $organisationId)->where('type', $type)->first();
    }

    protected function categoryOf(int $organisationId, string $name = 'Transport & travel'): int
    {
        return model(ExpenseCategoryModel::class)->where('organisation_id', $organisationId)->where('name', $name)->first()->id;
    }

    /**
     * An expense, not paid yet.
     */
    protected function makeExpense(int $organisationId, float $amount, array $attributes = []): Expense
    {
        $expenses = model(ExpenseModel::class);

        return $expenses->find($expenses->insert($attributes + [
            'organisation_id' => $organisationId,
            'category_id'     => $this->categoryOf($organisationId),
            'title'           => 'Taxi',
            'amount'          => $amount,
            'incurred_on'     => date('Y-m-d'),
        ]));
    }

    protected function payExpense(Expense $expense, float $amount, array $attributes = []): int
    {
        return model(ExpensePaymentModel::class)->insert($attributes + [
            'organisation_id' => $expense->organisation_id,
            'expense_id'      => $expense->id,
            'account_id'      => $this->accountOf($expense->organisation_id)->id,
            'amount'          => $amount,
            'paid_on'         => date('Y-m-d'),
        ]);
    }

    /**
     * The same record, as it is in the database now.
     *
     * @template T of object
     *
     * @param class-string $modelClass
     * @param T            $record
     *
     * @return T
     */
    protected function fresh(string $modelClass, object $record): object
    {
        return model($modelClass)->find($record->id);
    }

    // ── Requests ───────────────────────────────────────────────────

    /**
     * Send a request as the browser would, with a valid CSRF token.
     */
    protected function send(string $method, string $path, array $data = [], bool $htmx = false): TestResponse
    {
        $headers = ['X-CSRF-TOKEN' => csrf_hash(), 'Accept' => 'text/html'];

        if ($htmx) {
            $headers += ['HX-Request' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];
        }

        // Nothing of an earlier request may be left: in real use each request
        // starts clean.
        $superglobals = service('superglobals');
        $superglobals->setGetArray([]);
        $superglobals->setPostArray([]);
        $superglobals->setRequestArray([]);
        Services::resetSingle('response');
        Services::resetSingle('pager');

        $this->withHeaders($headers);
        // Only the body of a POST is parsed by PHP itself.
        $this->requestBody = in_array($method, ['PUT', 'PATCH', 'DELETE'], true) ? http_build_query($data) : '';

        return $this->call($method, $path, $method === 'GET' || $method === 'POST' ? $data : null);
    }

    protected function htmx(string $method, string $path, array $data = []): TestResponse
    {
        return $this->send($method, $path, $data, htmx: true);
    }

    /**
     * What HTMX is asked to do or show, from the HX-Trigger header.
     */
    protected function flashOf(TestResponse $response): array
    {
        return json_decode($response->response()->getHeaderLine('HX-Trigger'), true)['flash'] ?? [];
    }
}
