<?php

namespace Tests\Feature;

use App\Entities\Organisation;
use App\Models\DocumentModel;
use App\Models\OrganisationModel;
use Tests\Support\AppTestCase;

/**
 * @internal
 */
final class DocumentTest extends AppTestCase
{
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

    public function testADocumentCopiesTheDeliverablesWithTheirTax(): void
    {
        $owner   = $this->makeOwner($this->makeOrganisation(['vat_registered' => true]));
        $project = $this->makeProject($owner->getOrganisation());
        $this->addDeliverable($project, 100000);
        $this->addDeliverable($project, 50000, 1, 0);
        $this->actingAs($owner);

        $this->send('POST', 'documents', $this->form($project->id))->assertRedirect();

        $document = model(DocumentModel::class)->where('project_id', $project->id)->first();
        $this->assertCount(2, $document->lines);
        $this->assertSame(16.0, $document->lines[0]->tax_rate);
        $this->assertSame(0.0, $document->lines[1]->tax_rate);
        $this->assertSame(166000.0, $document->total);
        $this->assertSame('INV-' . date('ym') . '-001', $document->number);
    }

    public function testWithoutVatRegistrationNoTaxIsCharged(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->addDeliverable($project, 100000, 1, 16);
        $this->actingAs($owner);

        $this->send('POST', 'documents', $this->form($project->id))->assertRedirect();

        $document = model(DocumentModel::class)->where('project_id', $project->id)->first();
        $this->assertSame(100000.0, $document->total);
        $this->assertFalse($document->is_tax_invoice);
    }

    public function testTheDueDateCannotBeBeforeTheIssueDate(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->htmx('POST', 'documents', ['due_date' => '2020-01-01'] + $this->form($project->id));

        $response->assertOK();
        $response->assertSee('must be on or after');
        $this->seeNumRecords(0, 'documents', []);
    }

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

    public function testADocumentCanBeMarkedAsSent(): void
    {
        $owner    = $this->makeOwner();
        $document = $this->makeDocument($this->makeProject($owner->getOrganisation()), 1000);
        $this->actingAs($owner);
        $this->assertSame('Draft', $document->status_label);

        $this->send('PATCH', "documents/{$document->id}/sent")->assertRedirect();

        $this->assertSame('Sent', $this->fresh(DocumentModel::class, $document)->status_label);
    }

    private function form(int $projectId): array
    {
        return [
            'project_id'  => $projectId,
            'template_id' => auth()->user()->getOrganisation()->default_template_id,
            'type'        => 'invoice',
            'issue_date'  => date('Y-m-d'),
        ];
    }
}
