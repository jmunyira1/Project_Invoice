<?php

namespace Tests\Feature;

use App\Entities\Project;
use App\Libraries\DocumentWriter;
use App\Libraries\ProjectBilling;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\ProjectModel;
use Tests\Support\AppTestCase;

/**
 * What a project is worth, what is invoiced of it, and what it made.
 *
 * @internal
 */
final class ProjectFinancialsTest extends AppTestCase
{
    public function testAnAgreedValueOverridesTheDeliverables(): void
    {
        $project = $this->makeProject($this->makeOrganisation(), ['value' => 450000]);
        $this->addDeliverable($project, 10000);

        $this->assertSame(450000.0, $project->total_value);
        $this->assertSame(10000.0, $project->deliverables_total);
    }

    public function testTheBalanceIncludesVatWhenTheOrganisationIsRegistered(): void
    {
        $project = $this->makeProject($this->makeOrganisation(['vat_registered' => true]));
        $this->addDeliverable($project, 100000);

        $this->assertSame(100000.0, $project->total_value);
        $this->assertSame(16000.0, $project->tax_total);
        $this->assertSame(116000.0, $project->gross_value);

        $this->pay($project, 116000);
        $project = $this->fresh(ProjectModel::class, $project);

        $this->assertSame(0.0, $project->balance);
        $this->assertSame(100.0, $project->paid_percent);
    }

    public function testWithoutVatTheBalanceIsNet(): void
    {
        $project = $this->makeProject($this->makeOrganisation());
        $this->addDeliverable($project, 100000);

        $this->assertSame(0.0, $project->tax_total);
        $this->assertSame(100000.0, $project->gross_value);
        $this->assertSame(100000.0, $project->balance);
    }

    public function testAClientsTotalCountsAgreedValues(): void
    {
        $org    = $this->makeOrganisation();
        $client = $this->makeClient($org);
        $this->makeProject($org, ['value' => 500000], $client);
        $this->addDeliverable($this->makeProject($org, [], $client), 20000, 2);

        $this->assertSame(540000.0, $this->fresh(ClientModel::class, $client)->total_project_value);
    }

    // ── Invoicing a project ────────────────────────────────────────

    /**
     * Every invoice used to charge the whole project again.
     */
    public function testADepositAndTheBalanceAddUpToTheProject(): void
    {
        $project = $this->makeProject($this->makeOrganisation(['vat_registered' => true]));
        $this->addDeliverable($project, 100000);
        $this->addDeliverable($project, 50000, 1, 0);

        $deposit = $this->invoice($project, (new ProjectBilling($project))->part(60000, 'Deposit (40%)'));
        $project = $this->fresh(ProjectModel::class, $project);
        $this->assertSame([60000.0, 90000.0], [$deposit->subtotal, $project->left_to_invoice]);

        $rest    = $this->invoice($project, (new ProjectBilling($project))->rest());
        $project = $this->fresh(ProjectModel::class, $project);

        $this->assertSame(90000.0, $rest->subtotal);
        $this->assertSame(166000.0, round($deposit->total + $rest->total, 2)); // 150000 + 16% of 100000
        $this->assertSame([166000.0, 0.0, 166000.0], [$project->invoiced_total, $project->left_to_invoice, $project->client_total]);
        $this->assertSame([], (new ProjectBilling($project))->rest(), 'Nothing is left to invoice.');
    }

    /**
     * It used to give an invoice of 0.
     */
    public function testAProjectWithOnlyAnAgreedPriceIsInvoicedForThatPrice(): void
    {
        $project = $this->makeProject($this->makeOrganisation(), ['value' => 80000, 'title' => 'Shop system']);

        $invoice = $this->invoice($project, (new ProjectBilling($project))->rest());

        $this->assertSame([80000.0, 'Shop system'], [$invoice->total, $invoice->lines[0]->name]);
    }

    public function testAnotherAgreedPriceIsShownAsADifference(): void
    {
        $project = $this->makeProject($this->makeOrganisation(), ['value' => 90000]);
        $this->addDeliverable($project, 100000);

        $lines = (new ProjectBilling($project))->whole();

        $this->assertSame(['Design', 'Agreed discount'], array_column($lines, 'name'));
        $this->assertSame([100000.0, -10000.0], array_column($lines, 'unit_price'));
    }

    public function testACancelledInvoiceIsInvoicedAgain(): void
    {
        $project = $this->makeProject($this->makeOrganisation(), ['value' => 1000]);
        $invoice = $this->invoice($project, (new ProjectBilling($project))->rest());
        $this->assertSame(0.0, $this->fresh(ProjectModel::class, $project)->left_to_invoice);

        (new \App\Libraries\Settlement())->cancelDocument($invoice, 'Mistake');

        $this->assertSame(1000.0, $this->fresh(ProjectModel::class, $project)->left_to_invoice);
    }

    public function testADiscountOnAnInvoiceIsNotInvoicedLater(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation(), ['value' => 1000]);
        $this->actingAs($owner);

        $this->send('POST', 'documents', [
            'type'        => 'invoice', 'client_id' => $project->client_id, 'project_id' => $project->id,
            'template_id' => $owner->getOrganisation()->default_template_id, 'issue_date' => date('Y-m-d'),
            'lines'       => [['name' => 'Work', 'quantity' => 1, 'unit_price' => 1000]], 'discount' => 100,
        ])->assertRedirect();

        $project = $this->fresh(ProjectModel::class, $project);
        $this->assertSame([900.0, 0.0, 900.0], [$project->charged, $project->left_to_invoice, $project->balance]);
    }

    public function testAnInstallmentIsInvoicedForItsAmount(): void
    {
        $owner   = $this->makeOwner($this->makeOrganisation(['vat_registered' => true]));
        $project = $this->makeProject($owner->getOrganisation(), ['value' => 100000]);
        $id      = model(InstallmentModel::class)->insert(['organisation_id' => $owner->organisation_id, 'project_id' => $project->id, 'label' => 'First half', 'amount' => 58000]);
        $this->actingAs($owner);

        $query = ['type' => 'invoice', 'project_id' => $project->id, 'part' => 'installment', 'installment_id' => $id];
        $this->assertStringContainsString('50000', $this->send('GET', 'documents/create', $query)->response()->getBody());
        $this->send('POST', 'documents', [
            'type'        => 'invoice', 'client_id' => $project->client_id, 'project_id' => $project->id, 'installment_id' => $id,
            'template_id' => $owner->getOrganisation()->default_template_id, 'issue_date' => date('Y-m-d'),
            'lines'       => [['name' => 'First half', 'quantity' => 1, 'unit_price' => 50000]],
        ])->assertRedirect();

        $invoice = model(DocumentModel::class)->where('project_id', $project->id)->first();
        $this->assertSame(58000.0, $invoice->total);
        $this->seeInDatabase('installments', ['id' => $id, 'document_id' => $invoice->id]);

        // Paying the installment pays its invoice.
        $this->htmx('POST', 'payments', [
            'client_id' => $project->client_id, 'installment_id' => $id, 'amount' => 58000, 'method' => 'bank',
            'account_id' => $this->accountOf($owner->organisation_id, 'bank')->id, 'paid_on' => date('Y-m-d'),
        ])->assertStatus(204);
        $this->assertSame('Paid', $this->fresh(DocumentModel::class, $invoice)->status_label);
        $this->seeInDatabase('installments', ['id' => $id, 'status' => 'paid']);
    }

    // ── What it made ───────────────────────────────────────────────

    public function testTheProfitTakesOffTheExpenses(): void
    {
        $org     = $this->makeOrganisation();
        $project = $this->makeProject($org, ['value' => 10000]);
        $this->makeExpense($org->id, 2500, ['project_id' => $project->id]);
        $this->makeExpense($org->id, 999, ['project_id' => $project->id, 'voided_at' => date('Y-m-d H:i:s')]);
        $this->makeExpense($org->id, 777);

        $this->assertSame([2500.0, 7500.0], [$project->total_costs, $project->profit]);
    }

    public function testOnlyAllowedStatusChangesAreMade(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation(), ['status' => 'active']);
        $this->actingAs($owner);

        $response = $this->htmx('PATCH', "projects/{$project->id}/status", ['status' => 'draft']);
        $this->assertSame('danger', $this->flashOf($response)['level']);
        $this->seeInDatabase('projects', ['id' => $project->id, 'status' => 'active']);

        $response = $this->htmx('PATCH', "projects/{$project->id}/status", ['status' => 'completed']);
        $this->assertSame('success', $this->flashOf($response)['level']);
        $this->seeInDatabase('projects', ['id' => $project->id, 'status' => 'completed']);
    }

    public function testWhatIsOnRecordCannotBeDeletedWithTheProject(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $draft   = $this->makeDocument($project, 100);
        $this->actingAs($owner);

        $this->makeExpense($owner->organisation_id, 50, ['project_id' => $project->id]);
        $this->send('DELETE', "projects/{$project->id}")->assertSessionHas('error');
        $this->seeInDatabase('projects', ['id' => $project->id]);
        $this->send('DELETE', "clients/{$project->client_id}")->assertSessionHas('error');

        model(\App\Models\ExpenseModel::class)->where('project_id', $project->id)->delete();
        $this->send('DELETE', "projects/{$project->id}")->assertSessionHas('success');
        $this->dontSeeInDatabase('documents', ['id' => $draft->id]);
        $this->send('DELETE', "clients/{$project->client_id}")->assertSessionHas('success');
    }

    private function invoice(Project $project, array $lines): \App\Entities\Document
    {
        return (new DocumentWriter($project->organisation))->create([
            'type' => 'invoice', 'client_id' => $project->client_id, 'project_id' => $project->id,
        ], $lines);
    }
}
