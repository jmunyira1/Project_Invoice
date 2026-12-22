<?php

namespace App\Models;

use App\Entities\Client;
use CodeIgniter\Model;

class ClientModel extends Model
{
    protected $table         = 'clients';
    protected $returnType    = Client::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'name',
        'email',
        'phone',
        'kra_pin',
        'address',
    ];

    /**
     * Also select each client's number of projects, as projects_count.
     */
    public function withProjectsCount(): static
    {
        return $this->select('clients.*')
            ->select('(SELECT COUNT(*) FROM projects WHERE projects.client_id = clients.id) AS projects_count', false);
    }
}
