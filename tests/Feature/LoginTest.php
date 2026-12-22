<?php

namespace Tests\Feature;

use App\Exceptions\ForbiddenException;
use App\Models\UserModel;
use Tests\Support\AppTestCase;

/**
 * @internal
 */
final class LoginTest extends AppTestCase
{
    public function testLoggingInAndOut(): void
    {
        $user = $this->makeOwner(null, ['email' => 'jane@example.com']);

        $response = $this->send('POST', 'login', ['email' => 'jane@example.com', 'password' => 'correct horse battery']);
        $this->assertSame(rtrim(site_url('/'), '/'), rtrim($response->response()->getHeaderLine('Location'), '/'));
        $this->assertSame($user->id, auth()->id());

        $response = $this->send('POST', 'logout');
        $this->assertStringEndsWith('/login', $response->response()->getHeaderLine('Location'));
        $this->assertFalse(auth()->loggedIn());
    }

    public function testAWrongPasswordIsRefused(): void
    {
        $this->makeOwner(null, ['email' => 'jane@example.com']);

        $response = $this->send('POST', 'login', ['email' => 'jane@example.com', 'password' => 'wrong']);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertFalse(auth()->loggedIn());
    }

    public function testGuessingPasswordsIsSlowedDown(): void
    {
        $this->makeOwner(null, ['email' => 'jane@example.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->send('POST', 'login', ['email' => 'jane@example.com', 'password' => "guess {$i}"]);
        }
        // Even the right password has to wait now.
        $response = $this->send('POST', 'login', ['email' => 'jane@example.com', 'password' => 'correct horse battery']);

        $this->assertFalse(auth()->loggedIn());
        $response->assertSessionHas('error');
        $this->assertArrayNotHasKey('_ci_old_input', $_SESSION, 'The password must not be kept in the session.');
    }

    public function testRegistering(): void
    {
        $this->send('GET', 'register')->assertSee('Create account');

        $this->send('POST', 'register', [
            'name'     => 'Jane Doe', 'email' => 'jane@example.com',
            'password' => 'a long enough passphrase', 'password_confirm' => 'a long enough passphrase',
        ])->assertRedirect();

        $user = model(UserModel::class)->findByCredentials(['email' => 'jane@example.com']);
        $this->assertSame('Jane Doe', $user->name);
        $this->assertSame('member', $user->role);
        $this->assertFalse($user->is_super_admin);
        $this->assertNull($user->organisation_id);

        // Until someone links the account to an organisation there is nothing to see.
        $this->expectException(ForbiddenException::class);
        $this->send('GET', '/');
    }

    public function testNobodyCanRegisterAsAnOwnerOrSuperAdmin(): void
    {
        $org = $this->makeOrganisation();

        $this->send('POST', 'register', [
            'name'            => 'Mallory', 'email' => 'mallory@example.com',
            'password'        => 'a long enough passphrase', 'password_confirm' => 'a long enough passphrase',
            'role'            => 'owner', 'is_super_admin' => 1, 'organisation_id' => $org->id,
        ]);

        $user = model(UserModel::class)->findByCredentials(['email' => 'mallory@example.com']);
        $this->assertSame(['member', false, null], [$user->role, $user->is_super_admin, $user->organisation_id]);
    }

    public function testAForgottenPasswordIsReplacedThroughAnEmailedLink(): void
    {
        $this->makeOwner(null, ['email' => 'jane@example.com']);

        $this->send('POST', 'login/magic-link', ['email' => 'jane@example.com'])->assertSee('Check your email');
        $body = service('email')->archive['body'];
        $this->assertSame(1, preg_match('/token=([0-9a-f]+)/', $body, $m), 'The email contains the link.');

        // The link logs in, and leads to the form for a new password ...
        $response = $this->send('GET', 'login/verify-magic-link', ['token' => $m[1]]);
        $this->assertStringEndsWith('/profile#password', $response->response()->getHeaderLine('Location'));
        $this->assertTrue(auth()->loggedIn());
        $this->session = $_SESSION;

        // ... which does not ask for the forgotten one.
        $this->assertStringNotContainsString('name="current_password"', $this->send('GET', 'profile')->response()->getBody());
        $new = ['password' => 'another good passphrase', 'password_confirmation' => 'another good passphrase'];
        $this->send('PUT', 'password', $new)->assertSessionHas('success');

        $this->assertFalse(auth()->check(['email' => 'jane@example.com', 'password' => 'correct horse battery'])->isOK());
        $this->assertTrue(auth()->check(['email' => 'jane@example.com', 'password' => 'another good passphrase'])->isOK());
    }

    public function testTheDemoLoginIsOnlyShownWhenTurnedOn(): void
    {
        $site               = config('Site');
        $site->demoEmail    = 'demo@example.com';
        $site->demoPassword = 'demo-password';

        $site->demo = false;
        $this->send('GET', 'login')->assertDontSee('demo-password');

        $site->demo = true;
        $this->send('GET', 'login')->assertSee('demo-password');
    }
}
