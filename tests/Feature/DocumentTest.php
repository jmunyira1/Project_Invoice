<?php

namespace Tests\Feature;

use App\Entities\Organisation;
use App\Libraries\DocumentWriter;
use App\Libraries\Settlement;
use App\Models\ClientModel;
use App\Models\DocumentLineModel;
use App\Models\DocumentModel;
use App\Models\OrganisationModel;
use App\Models\ProjectModel;
use App\Pdf\Template001;
use App\Pdf\Template002;
use App\Pdf\Template003;
use Tests\Support\AppTestCase;

/**
 * Quotes, invoices and delivery notes.
 *
 * @internal
 */
final class DocumentTest extends AppTestCase
{
    // ── VAT ────────────────────────────────────────────────────────

    public function testTheTaxRateDependsOnVatRegistration(): void
    {
        $org = new Organisation(['vat_registered' => false, 'default_tax_rate' => 16]);
        $this->assertSame(0.0, $org->effectiveTaxRate(null));
        $this->assertSame(0.0, $org->effectiveTaxRate(16.0));

        $org->vat_registered = true;
        $this->assertSame(16.0, $org->effectiveTaxRate(null));  // the default
        $this->assertSame(0.0, $org->effectiveTaxRate(0.0));    // a zero-rated item
        $this->assertSame(8.0, $org->effectiveTaxRate(8.0));    // a rate of its own
    }

    public function testTotalsIncludeVat(): void
    {
        $project  = $this->makeProject($this->makeOrganisation(['vat_registered' => true, 'etims_enabled' => true]));
        $document = $this->makeDocument($project, 450000, 16);

        $this->assertSame(450000.0, $document->subtotal);
        $this->assertSame(72000.0, $document->tax_total);
        $this->assertSame(522000.0, $document->total);
        $this->assertSame('Tax Invoice', $document->document_title);
    }

    public function testATaxInvoiceTitleNeedsEtims(): void
    {
        $org      = $this->makeOrganisation(['vat_registered' => true, 'etims_enabled' => false]);
        $document = $this->makeDocument($this->makeProject($org), 100000, 16);

        $this->assertSame(116000.0, $document->total); // VAT is still charged ...
        $this->assertFalse($document->is_tax_invoice); // ... but it is not called a tax invoice
        $this->assertSame('Invoice', $document->document_title);

        model(OrganisationModel::class)->update($org->id, ['etims_enabled' => true]);
        $this->assertSame('Tax Invoice', $this->fresh(DocumentModel::class, $document)->document_title);
    }

    // ── Writing ────────────────────────────────────────────────────

    public function testAnInvoiceIsWrittenWithItsOwnLines(): void
    {
        $owner  = $this->makeOwner($this->makeOrganisation(['vat_registered' => true, 'invoice_due_days' => 7]));
        $client = $this->makeClient($owner->getOrganisation());
        $this->actingAs($owner);
        $this->send('GET', 'documents/create')->assertSee('New Invoice');

        $this->send('POST', 'documents', $this->form($client->id, [
            ['name' => 'Router', 'quantity' => '2', 'unit_price' => '4500', 'unit_cost' => '3000'],
            ['name' => 'Exempt training', 'quantity' => '1', 'unit_price' => '1000', 'tax_rate' => '0'],
            ['name' => '', 'quantity' => '1', 'unit_price' => ''], // an empty line is left out
        ]))->assertRedirect();

        $invoice = model(DocumentModel::class)->where('client_id', $client->id)->first();
        $this->assertSame(['INV-' . date('ym') . '-001', 'Draft', null], [$invoice->number, $invoice->status_label, $invoice->project_id]);
        $this->assertCount(2, $invoice->lines);
        $this->assertSame([10000.0, 1440.0, 11440.0], [$invoice->subtotal, $invoice->tax_total, $invoice->total]);
        $this->assertSame(6000.0, $invoice->expected_cost);
    }

    public function testADiscountIsSharedOverTheVatRates(): void
    {
        $owner  = $this->makeOwner($this->makeOrganisation(['vat_registered' => true]));
        $client = $this->makeClient($owner->getOrganisation());
        $this->actingAs($owner);

        $this->send('POST', 'documents', $this->form($client->id, [
            ['name' => 'A', 'quantity' => '1', 'unit_price' => '3000'],
            ['name' => 'B', 'quantity' => '1', 'unit_price' => '1000', 'tax_rate' => '0'],
        ], ['discount' => '10', 'discount_type' => 'percent']))->assertRedirect();

        $invoice = model(DocumentModel::class)->where('client_id', $client->id)->first();
        $this->assertSame([3600.0, 432.0], [$invoice->subtotal, $invoice->tax_total]); // 16% of 2700

        // The editor shows the discount as one field again.
        $page = html_entity_decode($this->send('GET', "documents/{$invoice->id}/edit")->response()->getBody());
        $this->assertStringContainsString('"discount":"400"', $page);
        $this->assertStringNotContainsString('-300', $page);
    }

    public function testANewClientCanBeAddedWithTheInvoice(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        $this->send('POST', 'documents', $this->form('new', [['name' => 'Work', 'quantity' => 1, 'unit_price' => 100]], [
            'client_name' => 'Walk-in Ltd', 'client_phone' => '0712 345 678',
        ]))->assertRedirect();

        $client = model(ClientModel::class)->where('organisation_id', $owner->organisation_id)->first();
        $this->assertSame(['Walk-in Ltd', '0712 345 678'], [$client->name, $client->phone]);
        $this->seeInDatabase('documents', ['client_id' => $client->id, 'type' => 'invoice']);
    }

    public function testMistakesAreReported(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation());
        $lines  = [['name' => 'Work', 'quantity' => 1, 'unit_price' => 100]];
        $this->actingAs($owner);

        foreach ([
            'must be on or after'    => [$lines, ['due_date' => '2020-01-01']],
            'more than the total'    => [$lines, ['discount' => '101']],
            'Add at least one line'  => [[], []],
            'Line 1: say what it is' => [[['name' => '', 'quantity' => 1, 'unit_price' => 5]], []],
            'Line 1: enter how many' => [[['name' => 'X', 'quantity' => 'two', 'unit_price' => 5]], []],
            'amount is too large'    => [[['name' => 'X', 'quantity' => 90_000_000, 'unit_price' => 900_000_000]], []],
            'Check the year'         => [$lines, ['issue_date' => '0026-12-23']],
        ] as $message => [$submitted, $data]) {
            $this->send('POST', 'documents', $this->form($client->id, $submitted, $data))->assertRedirect();
            $this->assertStringContainsString($message, implode(' ', session('_ci_validation_errors') ?? []), $message);
        }
        $this->seeNumRecords(0, 'documents', []);
    }

    public function testADraftCanBeChangedAndDeleted(): void
    {
        $owner = $this->makeOwner();
        $draft = $this->makeDocument($this->makeClient($owner->getOrganisation()), 1000);
        $this->actingAs($owner);

        $this->send('PATCH', "documents/{$draft->id}", $this->form($draft->client_id, [['name' => 'New', 'quantity' => 3, 'unit_price' => 50]]))->assertRedirect();
        $draft = $this->fresh(DocumentModel::class, $draft);
        $this->assertSame([150.0, 'New'], [$draft->total, $draft->lines[0]->name]);

        $this->send('DELETE', "documents/{$draft->id}")->assertRedirect();
        $this->seeNumRecords(0, 'documents', []);
        $this->seeNumRecords(0, 'document_lines', []);
    }

    public function testASentDocumentIsLocked(): void
    {
        $owner   = $this->makeOwner();
        $invoice = $this->makeInvoice($this->makeClient($owner->getOrganisation()), 1000);
        $this->actingAs($owner);

        $this->send('GET', "documents/{$invoice->id}/edit")->assertRedirect();
        $this->send('PATCH', "documents/{$invoice->id}", $this->form($invoice->client_id, [['name' => 'X', 'quantity' => 1, 'unit_price' => 1]]))->assertSessionHas('error');
        $this->send('DELETE', "documents/{$invoice->id}")->assertSessionHas('error');

        $this->assertSame(1000.0, $this->fresh(DocumentModel::class, $invoice)->total);
    }

    // ── Where it stands ────────────────────────────────────────────

    /**
     * What was due today used to be overdue already.
     */
    public function testWhatIsDueTodayIsNotOverdue(): void
    {
        $client = $this->makeClient($this->makeOrganisation());
        $label  = fn (string $due): string => $this->makeInvoice($client, 100, 0, ['due_date' => date('Y-m-d', strtotime($due))])->status_label;

        $this->assertSame('Unpaid', $label('today'));
        $this->assertSame('Overdue', $label('yesterday'));
        $this->assertSame('Unpaid', $label('tomorrow'));
    }

    public function testItIsMarkedAsSentAndCanBecomeADraftAgain(): void
    {
        $owner    = $this->makeOwner();
        $project  = $this->makeProject($owner->getOrganisation(), ['status' => 'quoted']);
        $document = $this->makeDocument($project, 1000);
        $this->actingAs($owner);
        $this->assertSame('Draft', $document->status_label);

        $this->send('POST', "documents/{$document->id}/sent")->assertRedirect();
        $this->assertSame('Unpaid', $this->fresh(DocumentModel::class, $document)->status_label);
        $this->assertSame('active', $this->fresh(ProjectModel::class, $project)->status);

        $this->send('POST', "documents/{$document->id}/draft")->assertRedirect();
        $this->assertSame('Draft', $this->fresh(DocumentModel::class, $document)->status_label);

        $this->send('POST', "documents/{$document->id}/sent");
        $this->pay($this->fresh(DocumentModel::class, $document), 10);
        $this->send('POST', "documents/{$document->id}/draft")->assertSessionHas('error');
        $this->assertSame('Part paid', $this->fresh(DocumentModel::class, $document)->status_label);
    }

    public function testCancellingAPaidInvoiceKeepsTheMoneyAsCredit(): void
    {
        $owner   = $this->makeOwner();
        $invoice = $this->makeInvoice($this->makeClient($owner->getOrganisation()), 1000);
        $this->pay($invoice, 600);
        $this->actingAs($owner);

        $this->htmx('GET', "documents/{$invoice->id}/cancel")->assertSee('KES 600.00');
        $this->htmx('POST', "documents/{$invoice->id}/cancel", ['reason' => 'Wrong price'])->assertStatus(204);

        $invoice = $this->fresh(DocumentModel::class, $invoice);
        $this->assertSame(['Cancelled', 0.0], [$invoice->status_label, $invoice->balance]);
        $this->assertSame([$invoice->client_id => 600.0], Settlement::creditByClient($owner->organisation_id));

        // The corrected copy takes the credit when it is sent.
        $this->send('POST', "documents/{$invoice->id}/copy", ['type' => 'invoice']);
        $copy = model(DocumentModel::class)->where('source_id', $invoice->id)->first();
        $this->send('POST', "documents/{$copy->id}/sent");
        $this->assertSame(400.0, $this->fresh(DocumentModel::class, $copy)->balance);
    }

    public function testAQuoteBecomesAnInvoice(): void
    {
        $owner = $this->makeOwner();
        $quote = $this->makeDocument($this->makeProject($owner->getOrganisation()), 1000, 0, ['type' => 'quote', 'sent_at' => date('Y-m-d H:i:s')]);
        $this->actingAs($owner);
        $this->assertSame('Waiting for answer', $quote->status_label);

        $this->send('POST', "documents/{$quote->id}/answer", ['accepted' => '0']);
        $this->assertSame('Declined', $this->fresh(DocumentModel::class, $quote)->status_label);

        $this->send('POST', "documents/{$quote->id}/copy", ['type' => 'invoice'])->assertRedirect();

        $this->assertSame('Accepted', $this->fresh(DocumentModel::class, $quote)->status_label);
        $invoice = model(DocumentModel::class)->where('source_id', $quote->id)->first();
        $this->assertSame(['invoice', 1000.0, 'Draft'], [$invoice->type, $invoice->total, $invoice->status_label]);
    }

    public function testADeliveryNoteHasNoPrices(): void
    {
        $org     = $this->makeOrganisation();
        $invoice = $this->makeInvoice($this->makeClient($org), 1000);
        model(DocumentLineModel::class)->insert(['document_id' => $invoice->id, 'name' => 'Discount', 'quantity' => 1, 'unit_price' => -100, 'total_price' => -100]);

        $note = (new DocumentWriter($org))->copy($invoice, 'delivery_note');

        $this->assertSame([0.0, 1], [$note->total, count($note->lines)]);
        $this->assertStringStartsWith('DN-', $note->number);
    }

    // ── Numbers ────────────────────────────────────────────────────

    public function testEachOrganisationHasItsOwnNumbers(): void
    {
        $first  = $this->makeOrganisation();
        $second = $this->makeOrganisation();
        $number = 'INV-' . date('ym') . '-001';

        $this->assertSame($number, $first->nextDocumentNumber('invoice'));
        $this->makeDocument($this->makeProject($first), 100, 0, ['number' => $number]);

        $this->assertSame($number, $second->nextDocumentNumber('invoice'));
        $this->makeDocument($this->makeProject($second), 100, 0, ['number' => $number]);

        $this->assertSame('INV-' . date('ym') . '-002', $first->nextDocumentNumber('invoice'));
        $this->assertSame('QT-' . date('ym') . '-001', $first->nextDocumentNumber('quote'));
    }

    public function testANumberIsNotUsedTwiceAfterADeletion(): void
    {
        $org     = $this->makeOrganisation();
        $project = $this->makeProject($org);
        $prefix  = 'INV-' . date('ym');
        $one     = $this->makeDocument($project, 100, 0, ['number' => "{$prefix}-001"]);
        $this->makeDocument($project, 100, 0, ['number' => "{$prefix}-002"]);
        model(DocumentModel::class)->delete($one->id);

        $this->assertSame("{$prefix}-003", $org->nextDocumentNumber('invoice'));
    }

    // ── The PDF ────────────────────────────────────────────────────

    public function testThePdfIsShownOrDownloaded(): void
    {
        $owner    = $this->makeOwner();
        $document = $this->makeDocument($this->makeProject($owner->getOrganisation()), 1000);
        $this->actingAs($owner);

        $response = $this->send('GET', "documents/{$document->id}/pdf");
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->response()->getBody());
        $this->assertStringStartsWith('inline;', $response->response()->getHeaderLine('Content-Disposition'));

        $response = $this->send('GET', "documents/{$document->id}/pdf", ['download' => 1]);
        $this->assertSame(
            "attachment; filename=\"{$document->number}.pdf\"",
            $response->response()->getHeaderLine('Content-Disposition'),
        );
    }

    /**
     * Nobody must take a draft or a cancelled invoice for a real one.
     */
    public function testDraftsAndCancelledDocumentsAreMarked(): void
    {
        $org    = $this->makeOrganisation();
        $client = $this->makeClient($org);
        $marks  = [
            'DRAFT'     => $this->makeDocument($client, 100),
            'CANCELLED' => $this->makeInvoice($client, 100, 0, ['voided_at' => '2026-12-04 10:00:00']),
            ''          => $this->makeInvoice($client, 100),
        ];

        foreach ($marks as $mark => $document) {
            foreach ([Template001::class, Template002::class, Template003::class] as $design) {
                $pdf = new $design($document, $org);
                $pdf->setCompression(false);
                preg_match('/BT ([\d.]+) [\d.]+ Td \[\((DRAFT|CANCELLED)\)\] TJ/', $pdf->generate(), $match);

                $this->assertSame($mark, $match[2] ?? '');
                $this->assertLessThan(210, (float) ($match[1] ?? 0), 'It starts on the left, or the page is too narrow for it.'); // of 595 points
            }
        }
    }

    public function testEveryKindOfDocumentCanBePrintedInEveryDesign(): void
    {
        $org    = $this->makeOrganisation(['vat_registered' => true, 'etims_enabled' => true]);
        $client = $this->makeClient($org, ['address' => "Line 1\nLine 2", 'kra_pin' => 'A000000000Z']);
        $this->actingAs($this->makeOwner($org));

        foreach (['template-001', 'template-002', 'template-003'] as $slug) {
            $templates = model(\App\Models\TemplateModel::class);
            $template  = $templates->where('slug', $slug)->first()?->id ?? $templates->insert(['name' => $slug, 'slug' => $slug]);

            foreach (['quote', 'invoice', 'delivery_note'] as $type) {
                $document = $this->makeInvoice($client, 1000, 16, ['type' => $type, 'template_id' => $template, 'due_date' => date('Y-m-d')]);
                $this->assertStringStartsWith('%PDF-', $this->send('GET', "documents/{$document->id}/pdf")->response()->getBody(), "{$slug} {$type}");
            }
        }
    }

    private function form(int|string $client, array $lines, array $data = []): array
    {
        return $data + [
            'type'        => 'invoice',
            'client_id'   => $client,
            'template_id' => auth()->user()->getOrganisation()->default_template_id,
            'issue_date'  => date('Y-m-d'),
            'lines'       => $lines,
        ];
    }
}
