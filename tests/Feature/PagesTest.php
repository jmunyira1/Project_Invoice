<?php

namespace Tests\Feature;

use App\Models\CostModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\ProjectFileModel;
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
            '/'               => 'No projects yet.', 'clients' => 'No clients yet.', 'clients/create' => 'Add New Client',
            'projects'        => 'No projects yet.', 'projects/create' => 'Project Title', 'documents' => 'No documents yet.',
            'documents/create' => 'Document Type', 'payments' => 'No payments recorded yet.', 'payments/create' => 'Payment Method',
            'templates'       => 'Classic', 'settings' => 'Organisation Details', 'settings?tab=team' => 'Team Members',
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
        $ids     = ['organisation_id' => $org->id, 'project_id' => $project->id];
        $this->addDeliverable($project, 1000);
        $this->addDeliverable($project, 500, 2, 8);
        model(CostModel::class)->insert(['project_id' => $project->id, 'title' => 'Hosting', 'amount' => 300, 'incurred_on' => '2026-12-01']);
        $invoice     = $this->makeDocument($project, 1000, 16, ['number' => 'INV-1', 'sent_at' => '2026-12-02 10:00:00', 'due_date' => '2026-12-10']);
        $installment = model(InstallmentModel::class)->insert($ids + ['label' => 'Deposit', 'amount' => 580, 'due_date' => '2026-12-05']);
        model(PaymentModel::class)->insert($ids + ['document_id' => $invoice->id, 'installment_id' => $installment, 'kind' => 'deposit', 'amount' => 160, 'method' => 'mpesa', 'reference' => 'QX1', 'paid_on' => date('Y-m-d')]);
        model(ProjectFileModel::class)->insert($ids + ['original_name' => 'brief.docx', 'path' => 'x', 'category' => 'brief', 'size' => 2048]);
        $this->actingAs($owner);

        $this->assertPage('/', 'INV-1');
        $this->assertPage('clients', 'Ampersand &amp; Sons &lt;b&gt;');
        $this->assertPage("clients/{$client->id}", '2,000.00');
        $this->assertPage("clients/{$client->id}/edit", 'Ampersand &amp; Sons');
        $this->assertPage('projects', '2                                    deliverables');
        $this->assertPage("projects/{$project->id}", 'Collected KES 160.00');   // of 1000 + 16% and 1000 + 8%
        $this->assertPage("projects/{$project->id}", 'KES 2,240.00');
        $this->assertPage("projects/{$project->id}", 'brief.docx');
        $this->assertPage("projects/{$project->id}/edit", 'value="2027-01-31"');
        $this->assertPage('documents', '1,160.00');                             // the total includes VAT
        $this->assertPage("documents/{$invoice->id}", 'Invoice: INV-1');
        $this->assertPage('payments', 'M-Pesa');
        $this->assertPage("payments/create?project_id={$project->id}", 'KES 1,000.00 outstanding');
    }

    public function testOutstandingCountsOnlyUnpaidSentInvoices(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $sent    = date('Y-m-d H:i:s');
        $invoice = $this->makeDocument($project, 1000, 16, ['sent_at' => $sent]);
        $this->makeDocument($project, 7777);                                          // not sent
        $this->makeDocument($project, 8888, 0, ['type' => 'quote', 'sent_at' => $sent]); // not an invoice
        model(PaymentModel::class)->insert([
            'organisation_id' => $project->organisation_id, 'project_id' => $project->id, 'document_id' => $invoice->id,
            'amount'          => 160, 'method' => 'cash', 'paid_on' => date('Y-m-d'),
        ]);
        $this->makeDocument($this->makeProject($this->makeOrganisation()), 9999, 0, ['sent_at' => $sent]); // not ours
        $this->actingAs($owner);

        $body = $this->send('GET', '/')->response()->getBody();

        $this->assertMatchesRegularExpression('/Outstanding.*?KES 1,000\.00.*?Unpaid sent invoices/s', $body);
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
        $this->assertStringContainsString($text, preg_replace('/\n/', '', $body), $path);
    }
}
