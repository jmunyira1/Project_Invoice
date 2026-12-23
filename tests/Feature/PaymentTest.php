<?php

namespace Tests\Feature;

use App\Libraries\Settlement;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use Tests\Support\AppTestCase;

/**
 * Money from clients: what it pays, giving it back, and cancelling it.
 *
 * @internal
 */
final class PaymentTest extends AppTestCase
{
    // ── What a payment pays ────────────────────────────────────────

    public function testAPaymentPaysItsInvoice(): void
    {
        $invoice = $this->makeInvoice($this->makeProject($this->makeOrganisation()), 1000, 16);

        $this->pay($invoice, 400);
        $invoice = $this->fresh(DocumentModel::class, $invoice);
        $this->assertSame([400.0, 760.0, 'Part paid'], [$invoice->total_paid, $invoice->balance, $invoice->status_label]);

        $this->pay($invoice, 760);
        $invoice = $this->fresh(DocumentModel::class, $invoice);
        $this->assertSame([0.0, 'Paid'], [$invoice->balance, $invoice->status_label]);
    }

    public function testMoneyWithoutAnInvoicePaysTheLongestDueFirst(): void
    {
        $client = $this->makeClient($this->makeOrganisation());
        $newer  = $this->makeInvoice($client, 1000, 0, ['issue_date' => '2026-12-01', 'due_date' => '2026-12-15']);
        $older  = $this->makeInvoice($client, 1000, 0, ['issue_date' => '2026-12-02', 'due_date' => '2026-12-05']);

        $payment = $this->pay($client, 1500);

        $this->assertSame(0.0, $this->fresh(DocumentModel::class, $older)->balance);
        $this->assertSame(500.0, $this->fresh(DocumentModel::class, $newer)->balance);
        $this->assertSame(0.0, $payment->credit);
    }

    public function testAPaymentForAnInstallmentPaysTheProjectsInvoice(): void
    {
        $project     = $this->makeProject($this->makeOrganisation());
        $invoice     = $this->makeInvoice($project, 5000);
        $installment = model(InstallmentModel::class)->insert([
            'organisation_id' => $project->organisation_id, 'project_id' => $project->id, 'label' => 'Deposit', 'amount' => 2000,
        ]);

        $payment = $this->pay($project, 2000, ['installment_id' => $installment]);

        $this->assertSame('installment', $payment->kind);
        $this->assertSame(3000.0, $this->fresh(DocumentModel::class, $invoice)->balance);
        $this->seeInDatabase('installments', ['id' => $installment, 'status' => 'paid']);
    }

    public function testMoneyForOneProjectDoesNotPayAnother(): void
    {
        $org    = $this->makeOrganisation();
        $client = $this->makeClient($org);
        $one    = $this->makeProject($org, ['title' => 'One'], $client);
        $two    = $this->makeInvoice($this->makeProject($org, ['title' => 'Two'], $client), 1000);

        $this->pay($one, 700);

        $this->assertSame(1000.0, $this->fresh(DocumentModel::class, $two)->balance);
        $this->assertSame([$client->id => 700.0], Settlement::creditByClient($org->id));

        // It can be used for the other project, but only when asked to.
        $this->assertSame(0.0, (new Settlement())->useCredit($two));
        $this->assertSame(700.0, (new Settlement())->useCredit($two, anyProject: true));
        $this->assertSame(300.0, $this->fresh(DocumentModel::class, $two)->balance);
        $this->assertSame([], Settlement::creditByClient($org->id));
    }

    public function testMoneyPaidInAdvanceIsUsedForTheNextInvoice(): void
    {
        $owner   = $this->makeOwner();
        $client  = $this->makeClient($owner->getOrganisation());
        $payment = $this->pay($client, 3000);
        $draft   = $this->makeDocument($client, 2000);
        $this->actingAs($owner);
        $this->assertSame(['deposit', 3000.0], [$payment->kind, $payment->credit]);

        $this->send('POST', "documents/{$draft->id}/sent")->assertRedirect();

        $this->assertSame('Paid', $this->fresh(DocumentModel::class, $draft)->status_label);
        $this->assertSame([$client->id => 1000.0], Settlement::creditByClient($client->organisation_id));
    }

    public function testTaxTheClientKeptBackCountsAsPaid(): void
    {
        $invoice = $this->makeInvoice($this->makeClient($this->makeOrganisation()), 100000);

        $payment = $this->pay($invoice, 95000, ['withheld' => 5000]);

        $this->assertSame('Paid', $this->fresh(DocumentModel::class, $invoice)->status_label);
        $this->assertSame([100000.0, 0.0], [$payment->value, $payment->credit]);
    }

    // ── Giving money back ──────────────────────────────────────────

    /**
     * Refunds used to be added to what the client had paid.
     */
    public function testARefundIsNotIncome(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation(), ['value' => 10000]);
        $invoice = $this->makeInvoice($project, 10000);
        $payment = $this->pay($invoice, 10000);
        $this->actingAs($owner);

        $this->htmx('POST', "payments/{$payment->id}/refund", $this->how($owner->organisation_id) + ['amount' => 4000])->assertStatus(204);

        $project = $this->fresh(ProjectModel::class, $project);
        $this->assertSame([6000.0, 4000.0, 60.0], [$project->total_paid, $project->balance, $project->paid_percent]);
        $this->assertSame(4000.0, $this->fresh(DocumentModel::class, $invoice)->balance);
        $this->assertSame(4000.0, $this->fresh(PaymentModel::class, $payment)->refunded);
        $this->seeInDatabase('payments', ['kind' => 'refund', 'refund_of' => $payment->id, 'amount' => 4000]);
    }

    public function testARefundTakesUnusedMoneyFirst(): void
    {
        $client  = $this->makeClient($this->makeOrganisation());
        $invoice = $this->makeInvoice($client, 1000);
        $payment = $this->pay($invoice, 1500);

        (new Settlement())->refund($payment, $this->how($client->organisation_id) + ['amount' => 500]);

        $this->assertSame(0.0, $this->fresh(DocumentModel::class, $invoice)->balance);
        $this->assertSame([], Settlement::creditByClient($client->organisation_id));
    }

    public function testNoMoreCanBeGivenBackThanWasPaid(): void
    {
        $owner   = $this->makeOwner();
        $payment = $this->pay($this->makeClient($owner->getOrganisation()), 1000);
        $this->actingAs($owner);
        $refund = fn (float $amount) => $this->htmx('POST', "payments/{$payment->id}/refund", $this->how($owner->organisation_id) + ['amount' => $amount]);

        $refund(700)->assertStatus(204);
        $refund(301)->assertSee('At most KES 300.00');
        $refund(300)->assertStatus(204);

        $this->seeNumRecords(2, 'payments', ['refund_of' => $payment->id]);
    }

    // ── Cancelling ─────────────────────────────────────────────────

    /**
     * A payment used to be deleted without a trace.
     */
    public function testACancelledPaymentStaysOnRecord(): void
    {
        $owner   = $this->makeOwner();
        $invoice = $this->makeInvoice($this->makeProject($owner->getOrganisation()), 1000);
        $this->actingAs($owner);
        $this->htmx('POST', 'payments', $this->form($invoice->client_id, ['document_id' => $invoice->id, 'amount' => 1000, 'generate_receipt' => 1]))->assertStatus(204);
        $payment = model(PaymentModel::class)->where('client_id', $invoice->client_id)->first();
        $receipt = $payment->receipt;

        $this->htmx('POST', "payments/{$payment->id}/cancel", ['reason' => ''])->assertSee('is-invalid');
        $this->assertSame('Paid', $this->fresh(DocumentModel::class, $invoice)->status_label);
        $this->htmx('POST', "payments/{$payment->id}/cancel", ['reason' => 'Recorded twice'])->assertStatus(204);

        $this->assertSame('Unpaid', $this->fresh(DocumentModel::class, $invoice)->status_label);
        $this->assertSame('Cancelled', $this->fresh(DocumentModel::class, $receipt)->status_label);
        $this->seeInDatabase('payments', ['id' => $payment->id, 'amount' => 1000, 'void_reason' => 'Recorded twice']);
        $this->send('GET', "payments/{$payment->id}")->assertSee('Recorded twice');
        $this->assertStringNotContainsString("payments/{$payment->id}\"", $this->send('GET', 'payments')->response()->getBody());
    }

    public function testAPaymentWithARefundCannotBeCancelled(): void
    {
        $owner   = $this->makeOwner();
        $invoice = $this->makeInvoice($this->makeClient($owner->getOrganisation()), 1000);
        $payment = $this->pay($invoice, 1000);
        $refund  = (new Settlement())->refund($payment, $this->how($owner->organisation_id) + ['amount' => 1000]);
        $this->actingAs($owner);

        $this->htmx('POST', "payments/{$payment->id}/cancel", ['reason' => 'Oops'])->assertSee('Cancel that refund first');
        $this->assertNull($this->fresh(PaymentModel::class, $payment)->voided_at);

        // Without the refund, the client has paid the invoice again.
        $this->htmx('POST', "payments/{$refund->id}/cancel", ['reason' => 'Oops'])->assertStatus(204);
        $this->assertSame(0.0, $this->fresh(DocumentModel::class, $invoice)->balance);
    }

    public function testPayingAndCancellingUpdatesTheInstallment(): void
    {
        $owner        = $this->makeOwner();
        $project      = $this->makeProject($owner->getOrganisation());
        $installments = model(InstallmentModel::class);
        $id           = $installments->insert([
            'organisation_id' => $project->organisation_id, 'project_id' => $project->id, 'label' => 'All', 'amount' => 50000,
        ]);
        $this->actingAs($owner);

        $this->htmx('POST', 'payments', $this->form($project->client_id, ['installment_id' => $id]))->assertStatus(204);
        $this->seeInDatabase('installments', ['id' => $id, 'status' => 'paid']);

        $payment = model(PaymentModel::class)->where('project_id', $project->id)->first();
        $this->htmx('POST', "payments/{$payment->id}/cancel", ['reason' => 'Bounced'])->assertStatus(204);
        $this->seeInDatabase('installments', ['id' => $id, 'status' => 'pending']);
    }

    // ── The form ───────────────────────────────────────────────────

    public function testAPaymentCanComeWithAReceipt(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->htmx('POST', 'payments', $this->form($project->client_id, [
            'project_id' => $project->id, 'reference' => 'ABC123', 'generate_receipt' => 1,
        ]));

        $response->assertStatus(204);
        $payment = model(PaymentModel::class)->where('project_id', $project->id)->first();
        $receipt = model(DocumentModel::class)->where('type', 'receipt')->first();
        $this->assertSame($payment->id, $receipt->payment_id);
        $this->assertSame('REC-' . date('ym') . '-001', $receipt->number);
        $this->assertSame([50000.0, 'Issued'], [$receipt->amount, $receipt->status_label]);
        $response->assertHeader('HX-Redirect', route('documents.show', $receipt));
        $this->assertStringStartsWith('%PDF-', $this->send('GET', "documents/{$receipt->id}/pdf")->response()->getBody());

        // Asking again gives the same receipt.
        $this->send('POST', "payments/{$payment->id}/receipt")->assertRedirectTo(route('documents.show', $receipt));
        $this->seeNumRecords(1, 'documents', []);
    }

    public function testWithoutTheTickThereIsNoReceipt(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->htmx('POST', 'payments', $this->form($project->client_id, ['project_id' => $project->id]));

        $response->assertStatus(204);
        $response->assertHeader('HX-Refresh', 'true');
        $this->seeNumRecords(0, 'documents', []);
        $this->seeInDatabase('payments', ['project_id' => $project->id, 'client_id' => $project->client_id, 'amount' => 50000]);
    }

    public function testPayingADraftSendsItFirst(): void
    {
        $owner = $this->makeOwner();
        $draft = $this->makeDocument($this->makeClient($owner->getOrganisation()), 1000);
        $this->actingAs($owner);

        $this->htmx('GET', 'payments/create', ['document_id' => $draft->id])->assertSee('value="1000"');
        $this->htmx('POST', 'payments', $this->form($draft->client_id, ['document_id' => $draft->id, 'amount' => 1000]))->assertStatus(204);

        $draft = $this->fresh(DocumentModel::class, $draft);
        $this->assertNotNull($draft->sent_at);
        $this->assertSame('Paid', $draft->status_label);
    }

    public function testMistakesAreReported(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation());
        $other  = $this->makeInvoice($this->makeClient($owner->getOrganisation()), 1000);
        $this->actingAs($owner);

        $this->htmx('POST', 'payments', $this->form($client->id, ['amount' => 'lots', 'method' => 'barter']))->assertSee('is-invalid');
        $this->htmx('POST', 'payments', $this->form($client->id, ['document_id' => $other->id]))->assertSee('another client');

        $this->seeNumRecords(0, 'payments', []);
    }

    public function testTheClientPageShowsWhatIsOwed(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation(), ['name' => 'Wanjiku Traders']);
        $this->makeInvoice($client, 1000, 0, ['due_date' => date('Y-m-d', strtotime('-1 day'))]);
        $this->makeInvoice($client, 500, 0, ['due_date' => date('Y-m-d')]);
        $this->makeDocument($client, 9999); // a draft
        $this->actingAs($owner);

        $page = preg_replace('/\s+/', ' ', strip_tags($this->send('GET', "clients/{$client->id}")->response()->getBody()));

        $this->assertStringContainsString('Owes you KES 1,500.00', $page);
        $this->assertMatchesRegularExpression('/Of which overdue ?KES 1,000\.00/', $page);
        $this->send('GET', 'clients')->assertSee('1,500.00');
        $this->assertSame([$client->id => 1500.0], model(DocumentModel::class)->owedByClient($client->organisation_id));
    }

    private function form(int $clientId, array $data = []): array
    {
        $organisationId = model(ClientModel::class)->find($clientId)->organisation_id;

        return $data + ['client_id' => $clientId, 'amount' => 50000] + $this->how($organisationId);
    }

    private function how(int $organisationId): array
    {
        return [
            'account_id' => $this->accountOf($organisationId)->id,
            'method'     => 'mpesa',
            'paid_on'    => date('Y-m-d'),
        ];
    }
}
