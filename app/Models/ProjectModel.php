<?php

namespace App\Models;

use App\Entities\Project;
use CodeIgniter\Model;

class ProjectModel extends Model
{
    protected $table         = 'projects';
    protected $returnType    = Project::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'client_id',
        'title',
        'description',
        'value',
        'status',
        'due_date',
    ];

    /**
     * Also select each project's number of deliverables, as deliverables_count.
     */
    public function withDeliverablesCount(): static
    {
        return $this->select('projects.*')
            ->select('(SELECT COUNT(*) FROM deliverables WHERE deliverables.project_id = projects.id) AS deliverables_count', false);
    }

    /**
     * How many of an organisation's projects are in each status.
     *
     * @return array<string, int>
     */
    public function statusCounts(int $organisationId): array
    {
        $rows = $this->db->table($this->table)
            ->select('status, COUNT(*) AS total')
            ->where('organisation_id', $organisationId)
            ->groupBy('status')
            ->get()->getResultArray();

        return array_map(intval(...), array_column($rows, 'total', 'status'));
    }
}
