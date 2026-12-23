<?php

namespace Tests\Feature;

use App\Models\AccountMoveModel;
use App\Models\InstallmentModel;
use App\Models\ItemModel;
use App\Models\ProjectFileModel;
use App\Models\RepeatExpenseModel;
use App\Models\SubscriptionModel;
use App\Models\SupplierModel;
use Tests\Support\AppTestCase;

/**
 * Every page renders, empty and with data, and shows the right figures.
 *
 * @internal
 */
final class PagesTest extends AppTestCase
{
    public function testEveryPageRendersWithoutData(): void
    {
        $this->actingAs($this->makeOwner());

        foreach ([
            '/'                    => 'No client owes you anything.', 'clients' => 'No clients yet.', 'clients/create' => 'New Client',
            'projects'             => 'No projects yet.', 'projects/create' => 'Agreed price', 'documents' => 'No documents yet.',
            'documents/create'     => 'New Invoice', 'payments' => 'No payments found.', 'payments/create' => 'You have no clients yet.',
            'items'                => 'Add what you sell with its price.', 'items/create' => 'New Product or Service', 'subscriptions' => 'Hosting, maintenance, support', 'subscriptions/create' => 'New Repeat Service',
            'expenses'             => 'No expenses found.', 'expenses?show=to_pay' => 'You owe nobody anything.', 'expenses/create' => 'Record an Expense',
            'expense-categories'   => 'Freelancers', 'expense-categories/create' => 'New Category', 'repeat-expenses' => 'Nothing repeats yet.',
            'suppliers'            => 'Nobody yet.', 'suppliers/create' => 'New Supplier or Freelancer', 'accounts' => 'how much do you have now?', 'accounts/start' => 'How much do you have now?',
            'accounts/create'      => 'New Account', 'moves/create' => 'Move Between Accounts', 'moves/create?direction=in' => 'Money I put in',
            'reports'              => 'What came in, what it cost', 'reports/profit' => 'Total income', 'reports/profit?period=this_year' => 'Nothing was received or paid',
            'reports/money'        => 'M-Pesa', 'reports/sales' => 'Nothing here.', 'reports/owed-to-you' => 'Nothing here.',
            'reports/you-owe'      => 'Nothing here.', 'reports/tax' => 'not a tax calculation',
            'templates'            => 'Classic', 'settings' => 'Days a client has to pay', 'settings?tab=team' => 'Team Members',
            'settings?tab=account' => 'My Profile', 'settings?tab=password' => 'Change Password', 'profile' => 'Delete Account',
        ] as $path => $text) {
            $this->assertPage($path, $text);
        }
    }

    public function testEveryPageRendersWithData(): void
    {
        $owner   = $this->makeOwner($this->makeOrganisation(['vat_registered' => true]));
        $org     = $owner->getOrganisation();
        $client  = $this->makeClient($org, ['name' => 'Ampersand & Sons <b>', 'email' => 'a@example.com', 'phone' => '0700', 'address' => "Line 1\nLine 2"]);
        $project = $this->makeProject($org, ['title' => 'Website', 'due_date' => '2027-01-31', 'description' => 'Scope'], $client);
        $own     = ['organisation_id' => $org->id];
        $ids     = $own + ['project_id' => $project->id];
        $this->addDeliverable($project, 1000);
        $this->addDeliverable($project, 500, 2, 8);
        $invoice     = $this->makeInvoice($project, 1000, 16, ['number' => 'INV-1', 'due_date' => '2026-12-10', 'issue_date' => '2026-12-02']);
        $quote       = $this->makeDocument($client, 50, 0, ['number' => 'QT-1', 'type' => 'quote']);
        $installment = model(InstallmentModel::class)->insert($ids + ['label' => 'Deposit', 'amount' => 580, 'due_date' => '2026-12-05']);
        $payment     = $this->pay($invoice, 160, ['installment_id' => $installment, 'reference' => 'QX1']);
        model(ProjectFileModel::class)->insert($ids + ['original_name' => 'brief.docx', 'path' => 'x', 'category' => 'brief', 'size' => 2048]);
        $supplier = model(SupplierModel::class)->insert($own + ['name' => 'Fundi & Co', 'type' => 'freelancer', 'pay_to' => "0700\n<i>"]);
        $expense  = $this->makeExpense($org->id, 300, ['project_id' => $project->id, 'supplier_id' => $supplier, 'title' => 'Hosting <b>', 'foreign_currency' => 'USD', 'foreign_amount' => 2]);
        $this->payExpense($expense, 100, ['withheld' => 5, 'fee' => 7]);
        $repeat       = model(RepeatExpenseModel::class)->insert($own + ['title' => 'Rent', 'amount' => 900, 'period' => 'month', 'next_on' => '2099-01-31', 'anchor_day' => 31]);
        $item         = model(ItemModel::class)->insert($own + ['type' => 'product', 'name' => 'Laptop', 'unit_price' => 900, 'unit_cost' => 700]);
        $subscription = model(SubscriptionModel::class)->insert($own + ['client_id' => $client->id, 'name' => 'Care plan', 'quantity' => 1, 'unit_price' => 1200, 'period' => 'year', 'next_on' => '2099-01-01', 'anchor_day' => 1, 'days_before' => 7]);
        $move         = model(AccountMoveModel::class)->insert($own + ['type' => 'owner_in', 'to_account_id' => $this->accountOf($org->id)->id, 'amount' => 50, 'moved_on' => date('Y-m-d')]);
        $this->actingAs($owner);

        $this->assertPage('/', 'INV-1');
        $this->assertPage('clients', 'Ampersand &amp; Sons &lt;b&gt;');
        $this->assertPage("clients/{$client->id}", '2,000.00');
        $this->assertPage("clients/{$client->id}/edit", 'Ampersand &amp; Sons');
        $this->assertPage("clients/{$client->id}/statement", 'INV-1');
        $this->assertPage('projects', '2 deliverables');
        $this->assertPage('projects?status=draft', 'No projects found.');
        $this->assertPage('projects?q=ampersand&status=active', '2 deliverables');
        $this->assertPage("projects/{$project->id}", 'KES 160.00');
        $this->assertPage("projects/{$project->id}", 'KES 2,240.00');            // 1000 + 16% and 1000 + 8%
        $this->assertPage("projects/{$project->id}", 'brief.docx');
        $this->assertPage("projects/{$project->id}/edit", 'value="2027-01-31"');
        $this->assertPage("projects/create?client_id={$client->id}", 'selected');
        $this->assertPage('documents', '1,160.00');                              // the total includes VAT
        $this->assertPage("documents/{$invoice->id}", '1,000.00');               // still to pay
        $this->assertPage("documents/{$quote->id}/edit", 'Edit Quote QT-1');
        $this->assertPage('payments', 'QX1');
        $this->assertPage("payments/{$payment->id}", 'QX1');
        $this->assertPage("payments/create?document_id={$invoice->id}", 'value="1000');
        $this->assertPage('expenses', 'Hosting &lt;b&gt;');
        $this->assertPage('expenses?show=to_pay', '195.00');
        $this->assertPage("expenses/{$expense->id}", 'USD 2.00');
        $this->assertPage("expenses/{$expense->id}/edit", 'Hosting &lt;b&gt;');
        $this->assertPage("expenses/{$expense->id}/pay", '0700');
        $this->assertPage('repeat-expenses', '31 Jan 2099');
        $this->assertPage("repeat-expenses/{$repeat}/edit", 'Rent');
        $this->assertPage('suppliers', '195.00');
        $this->assertPage("suppliers/{$supplier}", 'Fundi &amp; Co');
        $this->assertPage("suppliers/{$supplier}/edit", '&lt;i&gt;');
        $this->assertPage('items', 'Laptop');
        $this->assertPage("items/{$item}/edit", 'value="700');
        $this->assertPage('subscriptions', 'Care plan');
        $this->assertPage("subscriptions/{$subscription}/edit", 'Care plan');
        $this->assertPage('accounts', 'KES 103.00');                             // 160 + 50 - 100 - 7
        $this->assertPage("accounts/{$this->accountOf($org->id)->id}", 'Money I put in');
        $this->assertPage("moves/{$move}/cancel", 'Money I put in of KES 50.00');
        $this->assertPage('reports/profit', 'Clients');
        $this->assertPage('reports/tax', 'On your invoices');
    }

    public function testLongListsAreSplitIntoPages(): void
    {
        $owner = $this->makeOwner();
        for ($i = 1; $i <= 21; $i++) {
            $this->makeClient($owner->getOrganisation(), ['name' => sprintf('Client %02d', $i)]);
        }
        $this->actingAs($owner);

        $first = $this->send('GET', 'clients')->response()->getBody();
        $this->assertStringContainsString('Client 20', $first);
        $this->assertStringNotContainsString('Client 21', $first);
        $this->assertStringContainsString('page-link', $first);
        $this->assertPage('clients?page=2', 'Client 21');
    }

    private function assertPage(string $path, string $text): void
    {
        [$uri, $query] = explode('?', $path . '?');
        parse_str($query, $params);
        $response = $this->send('GET', $uri, $params);

        $this->assertSame(200, $response->response()->getStatusCode(), $path);
        $body = $response->response()->getBody();
        $this->assertStringContainsString('</html>', $body, $path);
        $this->assertTrue(str_contains(preg_replace('/\s+/', ' ', $body), $text), "{$path} does not show: {$text}");
    }
}
