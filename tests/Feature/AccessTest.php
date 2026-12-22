<?php

namespace Tests\Feature;

use App\Entities\Organisation;
use App\Exceptions\ForbiddenException;
use App\Models\CostModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\ProjectFileModel;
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
        foreach (['/', 'clients', 'projects/1', 'documents/1/pdf', 'payments', 'settings', 'templates', 'profile', 'admin'] as $path) {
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
            ['POST', "projects/{$theirs['project']}/costs"],
            ['DELETE', "projects/{$theirs['project']}/costs/{$theirs['cost']}"],
            ['POST', "projects/{$theirs['project']}/installments"],
            ['DELETE', "projects/{$theirs['project']}/installments/{$theirs['installment']}"],
            ['POST', "projects/{$theirs['project']}/files"],
            ['GET', "projects/{$theirs['project']}/files/{$theirs['file']}/download"],
            ['DELETE', "projects/{$theirs['project']}/files/{$theirs['file']}"],
            ['GET', "documents/{$theirs['document']}"], ['GET', "documents/{$theirs['document']}/pdf"],
            ['PATCH', "documents/{$theirs['document']}/sent"], ['DELETE', "documents/{$theirs['document']}"],
            ['DELETE', "payments/{$theirs['payment']}"],
        ] as [$method, $path]) {
            $this->assertRefused($method, $path, ['name' => 'Mine now', 'title' => 'Mine now', 'status' => 'cancelled']);
        }

        foreach (['clients', 'projects', 'documents', 'payments', '/'] as $list) {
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
        $payment = ['kind' => 'deposit', 'amount' => 10, 'method' => 'cash', 'paid_on' => date('Y-m-d')];

        $this->assertRefused('POST', 'projects', ['client_id' => $theirs['client'], 'title' => 'X']);
        $this->assertRefused('PATCH', "projects/{$mine->id}", ['client_id' => $theirs['client'], 'title' => 'X', 'status' => 'active']);
        $this->assertRefused('POST', 'documents', [
            'project_id' => $theirs['project'], 'template_id' => $owner->getOrganisation()->default_template_id,
            'type'       => 'invoice', 'issue_date' => date('Y-m-d'),
        ]);
        $this->assertRefused('POST', 'payments', $payment + ['project_id' => $theirs['project']]);
        $this->assertRefused('POST', 'payments', $payment + ['project_id' => $mine->id, 'document_id' => $theirs['document']]);
        $this->assertRefused('POST', 'payments', $payment + ['project_id' => $mine->id, 'installment_id' => $theirs['installment']]);
        $this->assertRefused('POST', "projects/{$mine->id}/installments", ['label' => 'X', 'amount' => 1, 'document_id' => $theirs['document']]);
        $this->assertRefused('DELETE', "projects/{$mine->id}/costs/{$theirs['cost']}");
        $this->assertRefused('GET', "projects/{$mine->id}/files/{$theirs['file']}/download");
        $this->assertRefused('GET', 'payments/create', ['project_id' => $theirs['project']]);

        $this->seeNumRecords(1, 'payments', []); // only theirs
    }

    public function testMissingRecordsAreNotFound(): void
    {
        $this->actingAs($this->makeOwner());

        $this->assertRefused('GET', 'clients/999999', [], PageNotFoundException::class);
        $this->assertRefused('GET', 'documents/999999/pdf', [], PageNotFoundException::class);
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
     * @return array<string, int>
     */
    private function organisationWithEverything(?Organisation $org = null): array
    {
        $org ??= $this->makeOrganisation();
        $client  = $this->makeClient($org, ['name' => 'Secret client']);
        $project = $this->makeProject($org, ['title' => 'Secret project'], $client);
        $ids     = ['organisation_id' => $org->id, 'project_id' => $project->id];

        return [
            'client'      => $client->id,
            'project'     => $project->id,
            'deliverable' => $this->addDeliverable($project, 100),
            'cost'        => model(CostModel::class)->insert(['project_id' => $project->id, 'title' => 'Secret', 'amount' => 1, 'incurred_on' => date('Y-m-d')]),
            'installment' => model(InstallmentModel::class)->insert($ids + ['label' => 'Secret', 'amount' => 1]),
            'file'        => model(ProjectFileModel::class)->insert($ids + ['original_name' => 'Secret.pdf', 'path' => 'project-files/none.pdf', 'size' => 1]),
            'document'    => $this->makeDocument($project, 100, 0, ['number' => 'SECRET-1', 'sent_at' => date('Y-m-d H:i:s')])->id,
            'payment'     => model(PaymentModel::class)->insert($ids + ['amount' => 1, 'method' => 'cash', 'paid_on' => date('Y-m-d')]),
        ];
    }
}
