<?php

namespace Tests\Feature;

use App\Models\ClientModel;
use Tests\Support\AppTestCase;

/**
 * Pop-up forms: loaded, submitted and shown again with their mistakes by HTMX.
 *
 * @internal
 */
final class ModalCrudTest extends AppTestCase
{
    public function testTheFormLoadsAsAFragment(): void
    {
        $this->actingAs($this->makeOwner());

        $response = $this->htmx('GET', 'clients/create');

        $response->assertOK();
        $response->assertSee('New Client');
        $this->assertStringNotContainsString('<html', $response->response()->getBody());
    }

    public function testCreatingAnswersWithARedirectHeader(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        $response = $this->htmx('POST', 'clients', ['name' => '  Acme Ltd ', 'email' => 'a@acme.test', 'phone' => '']);

        $response->assertStatus(204);
        $client = model(ClientModel::class)->where('organisation_id', $owner->organisation_id)->first();
        $this->assertSame('Acme Ltd', $client->name);
        $this->assertNull($client->phone);
        $response->assertHeader('HX-Redirect', route('clients.show', $client));
    }

    public function testMistakesAreShownInTheForm(): void
    {
        $this->actingAs($this->makeOwner());

        $response = $this->htmx('POST', 'clients', ['name' => '', 'email' => 'not-an-email']);

        $response->assertOK();
        $response->assertSee('is-invalid');
        $this->assertStringContainsString('value="not-an-email"', $response->response()->getBody());
        $this->seeNumRecords(0, 'clients', []);
    }

    public function testEditingUpdatesTheRecord(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation(), ['phone' => '0700']);
        $this->actingAs($owner);

        $this->htmx('GET', "clients/{$client->id}/edit")->assertSee('Edit Acme');
        $this->htmx('PATCH', "clients/{$client->id}", ['name' => 'New name'])->assertStatus(204);

        $client = $this->fresh(ClientModel::class, $client);
        $this->assertSame('New name', $client->name);
        $this->assertSame('0700', $client->phone, 'A field that was not submitted is left as it is.');
    }

    /**
     * A form can be sent before HTMX has taken it over, on a slow phone for
     * example. Without a token of its own it would then be refused.
     */
    public function testEveryPopUpFormHasItsOwnToken(): void
    {
        $owner = $this->makeOwner();
        $this->makeClient($owner->getOrganisation());
        $this->actingAs($owner);

        foreach (['clients', 'projects', 'payments', 'expenses', 'suppliers', 'accounts', 'moves', 'items', 'subscriptions'] as $page) {
            $form = $this->htmx('GET', "{$page}/create")->response()->getBody();
            $this->assertStringContainsString('name="' . csrf_token() . '"', $form, $page);
        }
    }

    public function testAProjectStartsWithTheClientItWasOpenedFrom(): void
    {
        $owner = $this->makeOwner();
        $this->makeClient($owner->getOrganisation(), ['name' => 'Beta']);
        $client = $this->makeClient($owner->getOrganisation(), ['name' => 'Acme & Sons']);
        $this->actingAs($owner);

        $form = $this->htmx('GET', "projects/create?client_id={$client->id}")->response()->getBody();
        $this->assertStringContainsString("<option value=\"{$client->id}\" selected>Acme &amp; Sons</option>", $form);

        $this->htmx('POST', 'projects', ['client_id' => $client->id, 'title' => 'Shop', 'status' => 'active', 'value' => '1500.50', 'due_date' => '2026-12-31'])->assertStatus(204);
        $this->seeInDatabase('projects', ['client_id' => $client->id, 'title' => 'Shop', 'status' => 'active', 'value' => 1500.5, 'due_date' => '2026-12-31']);
    }

    public function testFormsAlsoWorkWithoutHtmx(): void
    {
        $this->actingAs($this->makeOwner());

        $this->send('POST', 'clients', ['name' => 'Beta Co'])->assertRedirect();
        $this->seeInDatabase('clients', ['name' => 'Beta Co']);

        $this->send('POST', 'clients', ['name' => ''])->assertRedirect();
        $this->seeNumRecords(1, 'clients', []);
    }
}
