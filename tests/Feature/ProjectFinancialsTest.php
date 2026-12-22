<?php

namespace Tests\Feature;

use App\Models\ClientModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use Tests\Support\AppTestCase;

/**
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

        model(PaymentModel::class)->insert([
            'organisation_id' => $project->organisation_id, 'project_id' => $project->id, 'kind' => 'balance',
            'amount' => 116000, 'method' => 'mpesa', 'paid_on' => date('Y-m-d'),
        ]);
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
}
