<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * This app's own settings. Each can be set in .env, for example:
 *
 *   APP_NAME = 'Project Invoice'
 */
class Site extends BaseConfig
{
    /**
     * Shown on the login page, in emails and wherever there is no
     * organisation name to show.
     */
    public string $name = 'Project Invoice';

    /**
     * Show a demo login on the login page (APP_DEMO). Only for a public demo:
     * keep it off on a real deployment. It needs an email and password too,
     * which should be the demo account's (see SEED_ADMIN_PASSWORD).
     */
    public bool $demo = false;

    public string $demoEmail    = '';
    public string $demoPassword = '';

    /**
     * Passwords for the accounts that `php spark db:seed DatabaseSeeder`
     * creates. They come only from the environment, so none is kept in the
     * repository, and are used only when an account is created.
     *
     * SEED_ADMIN_PASSWORD    the demo account; if empty, one is generated and printed
     * SEED_ADMIN_SUPER_ADMIN make the demo account a super admin (default: no)
     * SEED_OWNER_PASSWORD    the owner's own super admin account; if empty, it is not created
     */
    public string $seedAdminPassword = '';

    public bool $seedAdminSuperAdmin = false;
    public string $seedOwnerPassword = '';

    public function __construct()
    {
        parent::__construct();

        $this->name                = (string) (env('APP_NAME') ?: $this->name);
        $this->demo                = filter_var(env('APP_DEMO', false), FILTER_VALIDATE_BOOL);
        $this->demoEmail           = (string) env('APP_DEMO_EMAIL', '');
        $this->demoPassword        = (string) env('APP_DEMO_PASSWORD', '');
        $this->seedAdminPassword   = (string) env('SEED_ADMIN_PASSWORD', '');
        $this->seedAdminSuperAdmin = filter_var(env('SEED_ADMIN_SUPER_ADMIN', false), FILTER_VALIDATE_BOOL);
        $this->seedOwnerPassword   = (string) env('SEED_OWNER_PASSWORD', '');
    }

    /**
     * Should the login page show the demo login?
     */
    public function showsDemoLogin(): bool
    {
        return $this->demo && $this->demoEmail !== '' && $this->demoPassword !== '';
    }
}
