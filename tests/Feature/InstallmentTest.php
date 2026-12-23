<?php

namespace Tests\Feature;

use App\Entities\Installment;
use App\Entities\Project;
use App\Models\InstallmentModel;
use App\Models\ProjectModel;
use Tests\Support\AppTestCase;

/**
 * @internal
 */
final class InstallmentTest extends AppTestCase
{
    public function testTheStatusFollowsPaymentsAndTheDueDate(): void
    {
        $project     = $this->makeProject($this->makeOrganisation());
        $installment = $this->makeInstallment($project, ['amount' => 50000, 'due_date' => date('Y-m-d', strtotime('-3 days'))]);

        $installment->syncStatus();
        $this->seeInDatabase('installments', ['id' => $installment->id, 'status' => 'overdue']);

        $this->payFor($installment, 20000);
        $installment = $this->fresh(InstallmentModel::class, $installment);
        $this->assertSame(20000.0, $installment->paid);
        $this->assertSame(30000.0, $installment->balance);
        $this->assertSame('overdue', $installment->effective_status); // still past due

        $this->payFor($installment, 30000);
        $installment->syncStatus();
        $this->assertSame('paid', $installment->effective_status);
        $this->assertSame(0.0, $installment->balance);
        $this->seeInDatabase('installments', ['id' => $installment->id, 'status' => 'paid']);
    }

    public function testBeforeTheDueDateItIsPendingOrPartial(): void
    {
        $project     = $this->makeProject($this->makeOrganisation());
        $installment = $this->makeInstallment($project, ['amount' => 10000, 'due_date' => date('Y-m-d', strtotime('+7 days'))]);
        $this->assertSame('pending', $installment->effective_status);

        $this->payFor($installment, 4000);
        $this->assertSame('partial', $this->fresh(InstallmentModel::class, $installment)->effective_status);
    }

    public function testInstallmentsAreAddedInOrder(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $this->send('POST', "projects/{$project->id}/installments", ['label' => 'Deposit', 'amount' => 15000])->assertRedirect();
        $this->send('POST', "projects/{$project->id}/installments", ['label' => 'Balance', 'amount' => 5000])->assertRedirect();

        $this->seeInDatabase('installments', ['project_id' => $project->id, 'label' => 'Deposit', 'sort_order' => 1, 'status' => 'pending']);
        $this->seeInDatabase('installments', ['project_id' => $project->id, 'label' => 'Balance', 'sort_order' => 2]);
    }

    public function testAMistakeIsShownWithoutChangingAnything(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->htmx('POST', "projects/{$project->id}/installments", ['label' => 'Deposit', 'amount' => '-5']);

        $this->assertSame('danger', $this->flashOf($response)['level']);
        $this->assertStringContainsString('amount', $this->flashOf($response)['message']);
        $response->assertSee('No installment plan yet.');
        $this->seeNumRecords(0, 'installments', []);
    }

    public function testAnInstallmentCanBeChanged(): void
    {
        $owner       = $this->makeOwner();
        $project     = $this->makeProject($owner->getOrganisation());
        $invoice     = $this->makeInvoice($project->client, 10000, 0, ['project_id' => $project->id]);
        $installment = $this->makeInstallment($project, ['document_id' => $invoice->id, 'due_date' => '2026-01-15']);
        $this->actingAs($owner);

        $this->htmx('PATCH', "projects/{$project->id}/installments/{$installment->id}", ['label' => 'Last part', 'amount' => 10000, 'due_date' => '2099-02-01'])->assertSee('Last part');

        // It is still the one that was invoiced.
        $this->seeInDatabase('installments', ['id' => $installment->id, 'due_date' => '2099-02-01', 'status' => 'pending', 'document_id' => $invoice->id]);
    }

    public function testRemovingAnInstallmentKeepsItsPayments(): void
    {
        $owner       = $this->makeOwner();
        $project     = $this->makeProject($owner->getOrganisation());
        $installment = $this->makeInstallment($project);
        $this->payFor($installment, 100);
        $this->actingAs($owner);

        $this->htmx('DELETE', "projects/{$project->id}/installments/{$installment->id}")->assertOK();

        $this->seeNumRecords(0, 'installments', []);
        $this->seeInDatabase('payments', ['project_id' => $project->id, 'installment_id' => null, 'amount' => 100]);
    }

    private function makeInstallment(Project $project, array $attributes = []): Installment
    {
        $installments = model(InstallmentModel::class);

        return $installments->find($installments->insert($attributes + [
            'organisation_id' => $project->organisation_id,
            'project_id'      => $project->id,
            'label'           => 'Milestone 1',
            'amount'          => 1000,
            'sort_order'      => 1,
        ]));
    }

    private function payFor(Installment $installment, float $amount): void
    {
        $this->pay(model(ProjectModel::class)->find($installment->project_id), $amount, ['installment_id' => $installment->id]);
    }
}
