<?php

namespace Tests\Feature;

use App\Models\OrganisationModel;
use App\Models\UserModel;
use Tests\Support\AppTestCase;

/**
 * One's own account, the organisation's settings and its team.
 *
 * @internal
 */
final class AccountTest extends AppTestCase
{
    public function testChangingNameAndEmail(): void
    {
        $user = $this->makeOwner(null, ['email' => 'old@example.com']);
        $this->makeOwner(null, ['email' => 'taken@example.com']);
        $this->actingAs($user);

        $this->send('PATCH', 'profile', ['name' => 'New Name', 'email' => 'New@Example.com'])->assertSessionHas('success');
        $user = model(UserModel::class)->findById($user->id);
        $this->assertSame(['New Name', 'new@example.com'], [$user->name, $user->email]);

        $this->send('PATCH', 'profile', ['name' => 'New Name', 'email' => 'taken@example.com'])->assertSessionMissing('success');
        $this->assertSame('new@example.com', model(UserModel::class)->findById($user->id)->email);
    }

    public function testChangingThePasswordNeedsTheCurrentOne(): void
    {
        $user = $this->makeOwner(null, ['email' => 'jane@example.com']);
        $this->actingAs($user);
        $new = ['password' => 'another good passphrase', 'password_confirmation' => 'another good passphrase'];

        foreach (['password' => 'PUT', 'settings/password' => 'PATCH'] as $path => $method) {
            $this->send($method, $path, $new + ['current_password' => 'wrong'])->assertSessionMissing('success');
            $this->send($method, $path, $new)->assertSessionMissing('success');
            $this->assertStringNotContainsString('another good passphrase', json_encode($_SESSION));
        }
        $this->assertTrue(auth()->check(['email' => 'jane@example.com', 'password' => 'correct horse battery'])->isOK());

        $this->send('PATCH', 'settings/password', $new + ['current_password' => 'correct horse battery'])->assertSessionHas('success');
        $this->assertTrue(auth()->check(['email' => 'jane@example.com', 'password' => 'another good passphrase'])->isOK());
    }

    public function testDeletingOnesAccountNeedsThePassword(): void
    {
        $user = $this->makeOwner();
        $this->actingAs($user);

        $this->send('DELETE', 'profile', ['delete_password' => 'wrong'])->assertRedirect();
        $this->seeInDatabase('users', ['id' => $user->id]);

        $this->send('DELETE', 'profile', ['delete_password' => 'correct horse battery'])->assertRedirect();
        $this->dontSeeInDatabase('users', ['id' => $user->id]);
        $this->dontSeeInDatabase('auth_identities', ['user_id' => $user->id]);
        $this->assertFalse(auth()->loggedIn());
    }

    public function testChangingTheOrganisation(): void
    {
        $owner = $this->makeOwner($this->makeOrganisation(['etims_enabled' => true]));
        $this->actingAs($owner);

        $this->send('PATCH', 'settings/organisation', [
            'name' => 'New Name', 'email' => 'new@example.com', 'currency' => 'USD', 'kra_pin' => 'P1', 'vat_registered' => '1', 'default_tax_rate' => '',
            'invoice_due_days' => '0', 'quote_valid_days' => '60', 'invoice_notes' => 'Thank you',
        ])->assertSessionHas('success');

        $org = model(OrganisationModel::class)->find($owner->organisation_id);
        $this->assertSame(['New Name', 'USD', true, 16.0], [$org->name, $org->currency, $org->vat_registered, $org->default_tax_rate]);
        $this->assertFalse($org->etims_enabled, 'A box that was unticked is off.');
        $this->assertSame(['2026-12-01', '2027-01-30', 'Thank you'], [$org->dueDate('invoice', '2026-12-01'), $org->dueDate('quote', '2026-12-01'), $org->invoice_notes]);

        $this->send('PATCH', 'settings/organisation', ['name' => 'X', 'email' => 'new@example.com', 'currency' => 'BTC'])->assertSessionMissing('success');
        $this->seeInDatabase('organisations', ['id' => $org->id, 'currency' => 'USD']);
    }

    public function testAddingATeamMember(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);
        $form = ['name' => 'Sam', 'email' => 'Sam@example.com', 'role' => 'member', 'password' => 'temporary-pw'];

        $this->send('POST', 'settings/team', $form)->assertSessionHas('success');
        $sam = model(UserModel::class)->findByCredentials(['email' => 'sam@example.com']);
        $this->assertSame([$owner->organisation_id, 'member', true], [$sam->organisation_id, $sam->role, (bool) $sam->active]);
        $this->assertTrue(auth()->check(['email' => 'sam@example.com', 'password' => 'temporary-pw'])->isOK());

        // The same email again: refused, and the password is not kept.
        $this->send('POST', 'settings/team', $form)->assertSessionMissing('success');
        $this->assertStringNotContainsString('temporary-pw', json_encode($_SESSION));
        $this->assertSame('Sam', $_SESSION['_ci_old_input']['post']['name']);
    }

    public function testAnOrganisationAlwaysKeepsAnOwner(): void
    {
        $org    = $this->makeOrganisation();
        $owner  = $this->makeOwner($org);
        $member = $this->makeUser($org);
        $this->actingAs($owner);

        $this->send('PATCH', "settings/team/{$owner->id}/role", ['role' => 'member'])->assertSessionHas('error');
        $this->send('DELETE', "settings/team/{$owner->id}")->assertSessionHas('error');
        $this->seeInDatabase('users', ['id' => $owner->id, 'role' => 'owner']);

        $this->send('PATCH', "settings/team/{$member->id}/role", ['role' => 'owner'])->assertSessionHas('success');
        $this->send('PATCH', "settings/team/{$owner->id}/role", ['role' => 'member'])->assertSessionHas('success');
        $this->seeInDatabase('users', ['id' => $owner->id, 'role' => 'member']);
    }

    public function testRemovingATeamMember(): void
    {
        $org    = $this->makeOrganisation();
        $member = $this->makeUser($org, ['email' => 'sam@example.com']);
        $this->actingAs($this->makeOwner($org));

        $this->send('DELETE', "settings/team/{$member->id}")->assertSessionHas('success');

        $this->dontSeeInDatabase('users', ['id' => $member->id]);
        $this->assertFalse(auth()->check(['email' => 'sam@example.com', 'password' => 'correct horse battery'])->isOK());
    }

    public function testMembersDoNotSeeTheOrganisationForm(): void
    {
        $this->actingAs($this->makeUser($this->makeOrganisation()));

        $response = $this->send('GET', 'settings');
        $response->assertSee('My Profile');
        $response->assertDontSee('Save Organisation Details');
    }
}
