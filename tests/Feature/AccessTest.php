<?php

namespace Tests\Feature;

use App\Entities\Organisation;
use App\Exceptions\ForbiddenException;
use App\Models\AccountMoveModel;
use App\Models\InstallmentModel;
use App\Models\ItemModel;
use App\Models\PaymentModel;
use App\Models\ProjectFileModel;
use App\Models\RepeatExpenseModel;
use App\Models\SubscriptionModel;
use App\Models\SupplierModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use Tests\Support\AppTestCase;
use Throwable;

/**
 * Who may see and change what.
 *
 * @internal
 */
final class AccessTest extends AppTestCase
{
    public function testGuestsAreSentToTheLoginPage(): void
    {
        foreach (['/', 'clients', 'projects/1', 'documents/1/pdf', 'payments', 'expenses', 'accounts', 'reports/export', 'settings', 'templates', 'profile', 'admin'] as $path) {
            $this->assertStringEndsWith('/login', $this->send('GET', $path)->response()->getHeaderLine('Location'), $path);
        }
    }

    public function testAUserWithoutAnOrganisationIsStopped(): void
    {
        $this->actingAs($this->makeUser(null));

        $this->assertRefused('GET', '/');
        $this->assertRefused('GET', 'clients');
    }

    /**
     * The heart of the multi-tenancy: nothing of another organisation can be
     * seen or changed, whatever id is put in the URL.
     */
    public function testAnotherOrganisationsRecordsAreOutOfReach(): void
    {
        $theirs = $this->organisationWithEverything();
        $this->actingAs($this->makeOwner());

        foreach ([
            ['GET', "clients/{$theirs['client']}"], ['GET', "clients/{$theirs['client']}/edit"],
            ['PATCH', "clients/{$theirs['client']}"], ['DELETE', "clients/{$theirs['client']}"],
            ['GET', "projects/{$theirs['project']}"], ['GET', "projects/{$theirs['project']}/edit"],
            ['PATCH', "projects/{$theirs['project']}"], ['DELETE', "projects/{$theirs['project']}"],
            ['PATCH', "projects/{$theirs['project']}/status"],
            ['POST', "projects/{$theirs['project']}/deliverables"],
            ['PATCH', "projects/{$theirs['project']}/deliverables/{$theirs['deliverable']}"],
            ['DELETE', "projects/{$theirs['project']}/deliverables/{$theirs['deliverable']}"],
            ['POST', "projects/{$theirs['project']}/installments"],
            ['DELETE', "projects/{$theirs['project']}/installments/{$theirs['installment']}"],
            ['POST', "projects/{$theirs['project']}/files"],
            ['GET', "projects/{$theirs['project']}/files/{$theirs['file']}/download"],
            ['DELETE', "projects/{$theirs['project']}/files/{$theirs['file']}"],
            ['GET', "clients/{$theirs['client']}/statement"], ['GET', "clients/{$theirs['client']}/statement/pdf"],
            ['GET', "projects/{$theirs['project']}/documents/choose"],
            ...self::each("documents/{$theirs['document']}", ['', '/edit', '/pdf', '/cancel', '/etims', '/email'], ['/cancel', '/copy', '/answer', '/use-credit', '/etims', '/sent', '/draft', '/whatsapp', '/email', '/link']),
            ['PATCH', "documents/{$theirs['document']}"], ['DELETE', "documents/{$theirs['document']}"],
            ...self::each("payments/{$theirs['payment']}", ['', '/edit', '/refund', '/cancel'], ['/refund', '/cancel', '/receipt']),
            ['PATCH', "payments/{$theirs['payment']}"],
            ...self::each("expenses/{$theirs['expense']}", ['', '/edit', '/pay', '/cancel', '/receipt'], ['/pay', '/cancel']),
            ['PATCH', "expenses/{$theirs['expense']}"],
            ...self::each("expense-payments/{$theirs['expensePayment']}", ['/cancel'], ['/cancel']),
            ['GET', "expense-categories/{$theirs['category']}/edit"], ['PATCH', "expense-categories/{$theirs['category']}"], ['DELETE', "expense-categories/{$theirs['category']}"],
            ['GET', "repeat-expenses/{$theirs['repeat']}/edit"], ['PATCH', "repeat-expenses/{$theirs['repeat']}"], ['POST', "repeat-expenses/{$theirs['repeat']}/toggle"],
            ['GET', "suppliers/{$theirs['supplier']}"], ['GET', "suppliers/{$theirs['supplier']}/edit"], ['PATCH', "suppliers/{$theirs['supplier']}"], ['DELETE', "suppliers/{$theirs['supplier']}"],
            ['GET', "items/{$theirs['item']}/edit"], ['PATCH', "items/{$theirs['item']}"], ['DELETE', "items/{$theirs['item']}"],
            ['GET', "subscriptions/{$theirs['subscription']}/edit"], ['PATCH', "subscriptions/{$theirs['subscription']}"],
            ['PATCH', "subscriptions/{$theirs['subscription']}/status"], ['POST', "subscriptions/{$theirs['subscription']}/invoice"],
            ...self::each("accounts/{$theirs['account']}", ['', '/edit', '/check'], ['/toggle', '/check']),
            ['PATCH', "accounts/{$theirs['account']}"],
            ...self::each("moves/{$theirs['move']}", ['/cancel'], ['/cancel']),
        ] as [$method, $path]) {
            $this->assertRefused($method, $path, ['name' => 'Mine now', 'title' => 'Mine now', 'status' => 'cancelled', 'reason' => 'Mine now']);
        }

        foreach (['clients', 'projects', 'documents', 'payments', 'expenses', 'suppliers', 'items', 'subscriptions', 'repeat-expenses', 'accounts', 'reports/sales', 'reports/owed-to-you', 'reports/you-owe', '/'] as $list) {
            $this->assertStringNotContainsString('Secret', $this->send('GET', $list)->response()->getBody(), $list);
        }
        $this->seeInDatabase('clients', ['id' => $theirs['client'], 'name' => 'Secret client']);
        $this->seeInDatabase('projects', ['id' => $theirs['project'], 'title' => 'Secret project', 'status' => 'active']);
    }

    /**
     * Nor can their ids be smuggled in through a form on one's own project.
     */
    public function testFormsCannotPointAtAnotherOrganisation(): void
    {
        $theirs = $this->organisationWithEverything();
        $owner  = $this->makeOwner();
        $mine   = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);
        $myself  = ['client_id' => $mine->client_id];
        $payment = ['amount' => 10, 'method' => 'cash', 'paid_on' => date('Y-m-d'), 'account_id' => $this->accountOf($owner->organisation_id)->id];
        $invoice = [
            'type'  => 'invoice', 'template_id' => $owner->getOrganisation()->default_template_id, 'issue_date' => date('Y-m-d'),
            'lines' => [['name' => 'X', 'quantity' => 1, 'unit_price' => 1]],
        ];
        $expense = ['title' => 'X', 'amount' => 10, 'incurred_on' => date('Y-m-d'), 'category_id' => $this->categoryOf($owner->organisation_id)];

        $this->assertRefused('POST', 'projects', ['client_id' => $theirs['client'], 'title' => 'X']);
        $this->assertRefused('PATCH', "projects/{$mine->id}", ['client_id' => $theirs['client'], 'title' => 'X', 'status' => 'active']);
        $this->assertRefused('POST', 'documents', $invoice + ['client_id' => $theirs['client']]);
        $this->assertRefused('POST', 'documents', $invoice + $myself + ['project_id' => $theirs['project']]);
        $this->assertRefused('POST', 'documents', $invoice + $myself + ['project_id' => $mine->id, 'installment_id' => $theirs['installment']]);
        $this->assertRefused('POST', 'payments', $payment + ['client_id' => $theirs['client']]);
        $this->assertRefused('POST', 'payments', $payment + $myself + ['project_id' => $theirs['project']]);
        $this->assertRefused('POST', 'payments', $payment + $myself + ['project_id' => $mine->id, 'document_id' => $theirs['document']]);
        $this->assertRefused('POST', 'payments', $payment + $myself + ['project_id' => $mine->id, 'installment_id' => $theirs['installment']]);
        $this->assertRefused('POST', 'payments', ['account_id' => $theirs['account']] + $payment + $myself);
        $this->assertRefused('POST', "projects/{$mine->id}/installments", ['label' => 'X', 'amount' => 1, 'document_id' => $theirs['document']]);
        $this->assertRefused('POST', 'expenses', ['category_id' => $theirs['category']] + $expense);
        $this->assertRefused('POST', 'expenses', $expense + ['project_id' => $theirs['project']]);
        $this->assertRefused('POST', 'expenses', $expense + ['document_id' => $theirs['document']]);
        $this->assertRefused('POST', 'expenses', $expense + ['paid' => 'now', 'account_id' => $theirs['account']]);
        $this->assertRefused('POST', 'moves', ['type' => 'owner_in', 'amount' => 1, 'moved_on' => date('Y-m-d'), 'to_account_id' => $theirs['account']]);
        $this->assertRefused('POST', 'subscriptions', ['client_id' => $theirs['client'], 'name' => 'X', 'quantity' => 1, 'unit_price' => 1, 'period' => 'month', 'next_on' => date('Y-m-d'), 'days_before' => 0]);
        $this->assertRefused('GET', "projects/{$mine->id}/files/{$theirs['file']}/download");
        $this->assertRefused('GET', 'payments/create', ['project_id' => $theirs['project']]);
        $this->assertRefused('GET', 'documents/create', ['client_id' => $theirs['client']]);
        $this->assertRefused('GET', 'expenses/create', ['supplier_id' => $theirs['supplier']]);

        // Another organisation's product is left out of the lines.
        $this->send('POST', 'documents', ['lines' => [['name' => 'X', 'quantity' => 1, 'unit_price' => 1, 'item_id' => $theirs['item'], 'subscription_id' => $theirs['subscription']]]] + $invoice + $myself)->assertRedirect();
        $this->seeInDatabase('document_lines', ['name' => 'X', 'item_id' => null, 'subscription_id' => null]);

        $this->seeNumRecords(1, 'payments', []); // only theirs
        $this->seeNumRecords(1, 'expenses', []);
        $this->seeNumRecords(1, 'account_moves', []);
    }

    public function testMissingRecordsAreNotFound(): void
    {
        $this->actingAs($this->makeOwner());

        $this->assertRefused('GET', 'clients/999999', [], PageNotFoundException::class);
        $this->assertRefused('GET', 'documents/999999/pdf', [], PageNotFoundException::class);
        $this->assertRefused('GET', 'reports/secrets', [], PageNotFoundException::class);
    }

    public function testMembersCannotManageTheOrganisation(): void
    {
        $org    = $this->makeOrganisation();
        $owner  = $this->makeOwner($org);
        $member = $this->makeUser($org);
        $this->actingAs($member);

        $this->assertRefused('PATCH', 'settings/organisation', ['name' => 'X', 'email' => 'x@example.com', 'currency' => 'USD']);
        $this->assertRefused('POST', 'settings/logo');
        $this->assertRefused('DELETE', 'settings/logo');
        $this->assertRefused('POST', 'settings/team', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'owner', 'password' => 'long enough pw']);
        $this->assertRefused('PATCH', "settings/team/{$member->id}/role", ['role' => 'owner']);
        $this->assertRefused('DELETE', "settings/team/{$owner->id}");
        $this->assertRefused('POST', "templates/{$org->default_template_id}/default");
        $this->assertRefused('GET', 'admin');
        foreach (['accounts', 'accounts/create', 'accounts/start', "accounts/{$this->accountOf($org->id)->id}", 'moves/create', 'reports', 'reports/profit', 'reports/profit/excel', 'reports/export'] as $page) {
            $this->assertRefused('GET', $page);
        }
        $this->assertRefused('POST', 'moves', ['type' => 'owner_out', 'amount' => 1]);

        // ... but can do the daily work.
        $this->send('POST', 'clients', ['name' => 'New client'])->assertRedirect();
        $this->seeInDatabase('clients', ['organisation_id' => $org->id, 'name' => 'New client']);
    }

    public function testOnlySuperAdminsReachTheAdminArea(): void
    {
        $this->actingAs($this->makeOwner(null, ['is_super_admin' => true]));

        $this->send('GET', 'admin')->assertOK();
    }

    public function testAFormWithoutItsCsrfTokenIsRefused(): void
    {
        $this->actingAs($this->makeOwner());

        $this->expectException(SecurityException::class);
        $this->withHeaders(['X-CSRF-TOKEN' => 'forged'])->call('POST', 'clients', ['name' => 'Forged']);
    }

    private function assertRefused(string $method, string $path, array $data = [], string $with = ForbiddenException::class): void
    {
        try {
            $response = $this->send($method, $path, $data);
        } catch (Throwable $e) {
            $this->assertInstanceOf($with, $e, "{$method} {$path}: {$e->getMessage()}");

            return;
        }

        $this->fail("{$method} {$path} was not refused, but answered " . $response->response()->getStatusCode());
    }

    /**
     * @param list<string> $get
     * @param list<string> $post
     *
     * @return list<array{string, string}>
     */
    private static function each(string $path, array $get, array $post): array
    {
        return [
            ...array_map(static fn (string $end): array => ['GET', $path . $end], $get),
            ...array_map(static fn (string $end): array => ['POST', $path . $end], $post),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function organisationWithEverything(?Organisation $org = null): array
    {
        $org ??= $this->makeOrganisation();
        $client  = $this->makeClient($org, ['name' => 'Secret client']);
        $project = $this->makeProject($org, ['title' => 'Secret project'], $client);
        $ids      = ['organisation_id' => $org->id, 'project_id' => $project->id];
        $own      = ['organisation_id' => $org->id];
        $category = $this->categoryOf($org->id);
        $supplier = model(SupplierModel::class)->insert($own + ['name' => 'Secret supplier']);
        $expense  = $this->makeExpense($org->id, 1, ['project_id' => $project->id, 'title' => 'Secret expense', 'supplier_id' => $supplier]);

        return [
            'account'        => $this->accountOf($org->id)->id,
            'category'       => $category,
            'supplier'       => $supplier,
            'expense'        => $expense->id,
            'expensePayment' => $this->payExpense($expense, 1),
            'repeat'         => model(RepeatExpenseModel::class)->insert($own + ['category_id' => $category, 'title' => 'Secret rent', 'amount' => 1, 'period' => 'month', 'next_on' => '2099-01-01', 'anchor_day' => 1]),
            'item'           => model(ItemModel::class)->insert($own + ['type' => 'product', 'name' => 'Secret product', 'unit_price' => 1]),
            'subscription'   => model(SubscriptionModel::class)->insert($own + ['client_id' => $client->id, 'name' => 'Secret service', 'quantity' => 1, 'unit_price' => 1, 'period' => 'month', 'next_on' => '2099-01-01', 'anchor_day' => 1, 'days_before' => 0]),
            'move'           => model(AccountMoveModel::class)->insert($own + ['type' => 'owner_in', 'to_account_id' => $this->accountOf($org->id)->id, 'amount' => 1, 'moved_on' => date('Y-m-d')]),
            'client'      => $client->id,
            'project'     => $project->id,
            'deliverable' => $this->addDeliverable($project, 100),
            'installment' => model(InstallmentModel::class)->insert($ids + ['label' => 'Secret', 'amount' => 1]),
            'file'        => model(ProjectFileModel::class)->insert($ids + ['original_name' => 'Secret.pdf', 'path' => 'project-files/none.pdf', 'size' => 1]),
            'document'    => $this->makeDocument($project, 100, 0, ['number' => 'SECRET-1', 'sent_at' => date('Y-m-d H:i:s')])->id,
            'payment'     => model(PaymentModel::class)->insert($ids + ['client_id' => $client->id, 'amount' => 1, 'method' => 'cash', 'paid_on' => date('Y-m-d')]),
        ];
    }
}
