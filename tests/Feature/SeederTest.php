<?php

namespace Tests\Feature;

use App\Database\Seeds\DatabaseSeeder;
use App\Entities\User;
use App\Models\UserModel;
use Tests\Support\AppTestCase;

/**
 * @internal
 */
final class SeederTest extends AppTestCase
{
    public function testTheDemoAccountUsesThePasswordFromTheEnvironment(): void
    {
        config('Site')->seedAdminPassword = 'from the environment';
        config('Site')->seedOwnerPassword = '';

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(auth()->check(['email' => 'admin@demo.com', 'password' => 'from the environment'])->isOK());
        $this->assertFalse($this->account('admin@demo.com')->is_super_admin);
        $this->assertNull($this->account('munyira@munyira.co.ke'), 'Only created when it is given a password.');
        $this->seeNumRecords(3, 'templates', []);
    }

    public function testSeedingAgainKeepsPasswordsAndDemotesTheDemoAccount(): void
    {
        $site                      = config('Site');
        $site->seedAdminPassword   = 'the first one';
        $site->seedOwnerPassword   = 'the owner password';
        $site->seedAdminSuperAdmin = true;
        $this->seed(DatabaseSeeder::class);
        $this->assertTrue($this->account('admin@demo.com')->is_super_admin);
        $this->assertTrue($this->account('munyira@munyira.co.ke')->is_super_admin);

        $site->seedAdminPassword   = 'the second one';
        $site->seedAdminSuperAdmin = false;
        $this->seed(DatabaseSeeder::class);

        $this->assertFalse($this->account('admin@demo.com')->is_super_admin);
        $this->assertTrue(auth()->check(['email' => 'admin@demo.com', 'password' => 'the first one'])->isOK());
        $this->seeNumRecords(2, 'users', []);
    }

    public function testNoPasswordIsWrittenInTheSeeders(): void
    {
        foreach (glob(APPPATH . 'Database/Seeds/*.php') as $file) {
            $this->assertDoesNotMatchRegularExpression("/'password'\\s*=>\\s*'/", file_get_contents($file), $file);
        }
    }

    private function account(string $email): ?User
    {
        return model(UserModel::class)->findByCredentials(['email' => $email]);
    }
}
