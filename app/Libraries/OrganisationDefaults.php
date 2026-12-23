<?php

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/**
 * What every new organisation starts with, so that money can be recorded at
 * once: the usual accounts and expense categories. All can be renamed.
 */
class OrganisationDefaults
{
    private const ACCOUNTS = ['M-Pesa' => 'mpesa', 'Bank' => 'bank', 'Cash' => 'cash'];

    /**
     * Name => [is it a direct cost of the work sold?, the app's code for it].
     */
    private const CATEGORIES = [
        'Goods bought to resell'      => [1, 'goods'],
        'Freelancers'                 => [1, 'freelancers'],
        'Hosting & domains'           => [1, null],
        'Other job costs'             => [1, 'job'],
        'Software & subscriptions'    => [0, null],
        'Internet & airtime'          => [0, null],
        'Rent & electricity'          => [0, null],
        'Transport & travel'          => [0, null],
        'Tools & equipment'           => [0, null],
        'Marketing'                   => [0, null],
        'Licences & permits'          => [0, null],
        'Accountant & legal'          => [0, null],
        'M-Pesa & bank charges'       => [0, 'charges'],
        'Other'                       => [0, null],
    ];

    public static function create(int $organisationId): void
    {
        $db    = db_connect();
        $stamp = ['created_at' => Time::now()->toDateTimeString(), 'updated_at' => Time::now()->toDateTimeString()];

        $accounts = $categories = [];
        foreach (self::ACCOUNTS as $name => $type) {
            $accounts[] = ['organisation_id' => $organisationId, 'name' => $name, 'type' => $type, 'opened_on' => Time::today()->toDateString()] + $stamp;
        }
        foreach (self::CATEGORIES as $name => [$isDirect, $code]) {
            $categories[] = ['organisation_id' => $organisationId, 'name' => $name, 'is_direct' => $isDirect, 'code' => $code] + $stamp;
        }

        $db->table('accounts')->insertBatch($accounts);
        $db->table('expense_categories')->insertBatch($categories);
    }
}
