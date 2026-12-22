<?php

namespace Tests\Feature;

use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use Tests\Support\AppTestCase;

/**
 * @internal
 */
final class PaymentTest extends AppTestCase
{
    public function testAPaymentCanComeWithAReceipt(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->htmx('POST', 'payments', $this->form($project->id, ['reference' => 'ABC123', 'generate_receipt' => 1]));

        $response->assertStatus(204);
        $payment = model(PaymentModel::class)->where('project_id', $project->id)->first();
        $receipt = model(DocumentModel::class)->where('type', 'receipt')->first();
        $this->assertSame($payment->id, $receipt->payment_id);
        $this->assertSame('REC-' . date('ym') . '-001', $receipt->number);
        $this->assertSame(50000.0, $receipt->amount);
        $response->assertHeader('HX-Redirect', route('documents.show', $receipt));

        $this->assertStringStartsWith('%PDF-', $this->send('GET', "documents/{$receipt->id}/pdf")->response()->getBody());
    }

    public function testWithoutTheTickThereIsNoReceipt(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->htmx('POST', 'payments', $this->form($project->id));

        $response->assertOK();
        $this->assertSame('success', $this->flashOf($response)['level']);
        $this->seeNumRecords(0, 'documents', []);
        $this->seeInDatabase('payments', ['project_id' => $project->id, 'amount' => 50000]);
    }

    public function testPayingAndDeletingUpdatesTheInstallment(): void
    {
        $owner        = $this->makeOwner();
        $project      = $this->makeProject($owner->getOrganisation());
        $installments = model(InstallmentModel::class);
        $id           = $installments->insert([
            'organisation_id' => $project->organisation_id, 'project_id' => $project->id, 'label' => 'All', 'amount' => 50000,
        ]);
        $this->actingAs($owner);

        $this->htmx('POST', 'payments', $this->form($project->id, ['installment_id' => $id]))->assertOK();
        $this->seeInDatabase('installments', ['id' => $id, 'status' => 'paid']);

        $payment = model(PaymentModel::class)->where('project_id', $project->id)->first();
        $this->send('DELETE', "payments/{$payment->id}")->assertRedirect();
        $this->seeInDatabase('installments', ['id' => $id, 'status' => 'pending']);
    }

    public function testMistakesAreReported(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->htmx('POST', 'payments', $this->form($project->id, ['amount' => 'lots', 'method' => 'barter']));

        $this->assertSame('danger', $this->flashOf($response)['level']);
        $this->seeNumRecords(0, 'payments', []);
    }

    private function form(int $projectId, array $data = []): array
    {
        return $data + [
            'project_id' => $projectId,
            'kind'       => 'deposit',
            'amount'     => 50000,
            'method'     => 'mpesa',
            'paid_on'    => date('Y-m-d'),
        ];
    }
}
