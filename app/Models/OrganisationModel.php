<?php

namespace App\Models;

use App\Entities\Organisation;
use App\Libraries\OrganisationDefaults;
use CodeIgniter\Model;

class OrganisationModel extends Model
{
    protected $table         = 'organisations';
    protected $returnType    = Organisation::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'name',
        'slug',
        'email',
        'phone',
        'address',
        'kra_pin',
        'vat_registered',
        'default_tax_rate',
        'etims_enabled',
        'logo_path',
        'currency',
        'default_template_id',
        'invoice_due_days',
        'quote_valid_days',
        'invoice_notes',
        'money_since',
    ];
    protected $afterInsert = ['createDefaults'];

    /**
     * Give a new organisation its first accounts and expense categories.
     *
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    protected function createDefaults(array $event): array
    {
        OrganisationDefaults::create((int) $event['id']);

        return $event;
    }
}
