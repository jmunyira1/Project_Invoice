<?php

namespace App\Database\Seeds;

use App\Entities\User;
use App\Models\OrganisationModel;
use App\Models\TemplateModel;
use App\Models\UserModel;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * The demo organisation with its demo login, and the owner's own account.
 *
 * No password is kept here: each comes from the environment (see
 * Config\Site) and is used only when the account is created.
 */
class OrganisationSeeder extends Seeder
{
    public function run(): void
    {
        $site = config('Site');

        // ── Demo admin ─────────────────────────────────────────────
        // Its login can be shown to anyone (APP_DEMO), so it is a super admin
        // only if SEED_ADMIN_SUPER_ADMIN is true. That is applied on every
        // run, so seeding again also demotes a demo admin that an older
        // version of this seeder made a super admin.
        $demo = $this->seedOrganisation('demo-company', 'Demo Company', 'info@demo.com');

        $this->seedUser(
            email: 'admin@demo.com',
            attributes: [
                'name'            => 'Demo Admin',
                'organisation_id' => $demo,
                'role'            => 'owner',
                'is_super_admin'  => $site->seedAdminSuperAdmin,
            ],
            password: $site->seedAdminPassword,
            passwordEnv: 'SEED_ADMIN_PASSWORD',
        );

        // ── The owner's own account (super admin) ──────────────────
        if ($site->seedOwnerPassword === '') {
            $this->say('Skipped the owner account: SEED_OWNER_PASSWORD is not set.');

            return;
        }

        $own = $this->seedOrganisation('logia-tech', 'Logia Tech', 'munyira@munyira.co.ke');

        $this->seedUser(
            email: 'munyira@munyira.co.ke',
            attributes: [
                'name'            => 'Munyira Joseph',
                'organisation_id' => $own,
                'role'            => 'owner',
                'is_super_admin'  => true,
            ],
            password: $site->seedOwnerPassword,
            passwordEnv: 'SEED_OWNER_PASSWORD',
        );
    }

    /**
     * Create the organisation with this slug, or update the one that exists.
     */
    private function seedOrganisation(string $slug, string $name, string $email): int
    {
        $organisations = model(OrganisationModel::class);
        $data          = [
            'name'                => $name,
            'slug'                => $slug,
            'email'               => $email,
            'phone'               => '+254 711 318 428',
            'address'             => 'Nairobi, Kenya',
            'currency'            => 'KES',
            'default_template_id' => model(TemplateModel::class)->where('slug', 'template-001')->first()?->id,
        ];
        $existing = $organisations->where('slug', $slug)->first();

        if ($existing === null) {
            return (int) $organisations->insert($data);
        }

        $organisations->update($existing->id, $data);

        return $existing->id;
    }

    /**
     * Create the user with this email, or update the one that exists.
     *
     * The password is set only when the user is created: the one given or, if
     * that is empty, a generated one, printed so that someone can log in. A
     * user that already exists keeps its password.
     *
     * @param array<string, mixed> $attributes
     */
    private function seedUser(string $email, array $attributes, string $password, string $passwordEnv): void
    {
        $users    = model(UserModel::class);
        $existing = $users->findByCredentials(['email' => $email]);

        if ($existing !== null) {
            $users->update($existing->id, $attributes);
            $this->say("{$email} already exists, so its password was left unchanged.");

            return;
        }

        $plain = $password !== '' ? $password : bin2hex(random_bytes(12));
        $users->save(new User([
            ...$attributes,
            'email'    => $email,
            'password' => $plain,
            'active'   => true,
        ]));

        $this->say($password !== ''
            ? "Created {$email} with the password from {$passwordEnv}."
            : "Created {$email} with the generated password: {$plain}");
    }

    private function say(string $message): void
    {
        if (is_cli() && ENVIRONMENT !== 'testing') {
            CLI::write($message, 'yellow');
        }
    }
}
