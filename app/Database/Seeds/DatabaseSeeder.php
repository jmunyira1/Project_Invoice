<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * php spark db:seed DatabaseSeeder
 *
 * Safe to run again: it updates what it made before and never resets a
 * password.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TemplateSeeder::class);
        $this->call(OrganisationSeeder::class);
    }
}
