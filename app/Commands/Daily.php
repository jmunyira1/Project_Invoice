<?php

namespace App\Commands;

use App\Libraries\DailyWork;
use App\Models\OrganisationModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * What the dashboard also does when it is opened, for every organisation. Run
 * it once a day (see the README), so that nothing waits for somebody to log in.
 */
class Daily extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'app:daily';
    protected $description = 'Prepares the invoices of monthly and yearly services, and adds repeating expenses.';

    public function run(array $params): int
    {
        $result = EXIT_SUCCESS;

        foreach (model(OrganisationModel::class)->orderBy('id')->findAll() as $org) {
            try {
                $done = DailyWork::run($org);
                CLI::write("{$org->name}: {$done['invoices']} invoices prepared, {$done['expenses']} expenses added.");
            } catch (Throwable $e) {
                // The other organisations still get theirs.
                while (db_connect()->transRollback()) {
                }
                log_message('error', '[app:daily] {exception}', ['exception' => $e]);
                CLI::error("{$org->name}: {$e->getMessage()}");
                $result = EXIT_ERROR;
            }
        }

        return $result;
    }
}
