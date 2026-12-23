<?php

namespace App\Controllers;

use App\Models\DeliverableModel;
use CodeIgniter\HTTP\ResponseInterface;

class Deliverables extends BaseController
{
    private const RULES = [
        'name'        => 'required|max_length[255]',
        'description' => 'permit_empty|max_length[5000]',
        'quantity'    => 'required|numeric|greater_than_equal_to[0.01]|less_than[100000000]',
        'unit_price'  => ['label' => 'Unit price', 'rules' => 'required|numeric|greater_than_equal_to[0]|less_than[10000000000000]'],
        'tax_rate'    => ['label' => 'Tax rate', 'rules' => 'permit_empty|numeric|greater_than_equal_to[0]|less_than_equal_to[100]'],
    ];

    public function store(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);
        $data    = $this->validated(self::RULES);

        if ($data === null) {
            return $this->invalidCard($project);
        }

        model(DeliverableModel::class)->insert($data + ['project_id' => $project->id]);

        return $this->projectBody($project, 'Deliverable added.');
    }

    public function update(int $projectId, int $id): ResponseInterface
    {
        $project     = $this->findProject($projectId);
        $deliverable = $this->findInProject(DeliverableModel::class, $id, $project);
        $data        = $this->validated(self::RULES);

        if ($data === null) {
            return $this->invalidCard($project);
        }

        model(DeliverableModel::class)->update($deliverable->id, $data);

        return $this->projectBody($project, 'Deliverable updated.');
    }

    public function destroy(int $projectId, int $id): ResponseInterface
    {
        $project     = $this->findProject($projectId);
        $deliverable = $this->findInProject(DeliverableModel::class, $id, $project);

        model(DeliverableModel::class)->delete($deliverable->id);

        return $this->projectBody($project, 'Deliverable removed.');
    }
}
