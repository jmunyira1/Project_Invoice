<?php

namespace App\Models;

use App\Entities\Organisation;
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
    ];
}
