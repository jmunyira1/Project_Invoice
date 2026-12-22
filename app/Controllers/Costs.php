<?php

namespace App\Controllers;

use App\Models\CostModel;
use CodeIgniter\HTTP\ResponseInterface;

class Costs extends BaseController
{
    private const RULES = [
        'title'       => 'required|max_length[255]',
        'amount'      => 'required|numeric|greater_than_equal_to[0]|less_than[10000000000000]',
        'incurred_on' => ['label' => 'Date', 'rules' => 'required|valid_date[Y-m-d]'],
        'notes'       => 'permit_empty',
    ];

    public function store(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);
        $data    = $this->validated(self::RULES);

        if ($data === null) {
            return $this->invalidCard($project);
        }

        model(CostModel::class)->insert($data + ['project_id' => $project->id]);

        return $this->projectBody($project, 'Cost recorded.');
    }

    public function update(int $projectId, int $id): ResponseInterface
    {
        $project = $this->findProject($projectId);
        $cost    = $this->findInProject(CostModel::class, $id, $project);
        $data    = $this->validated(self::RULES);

        if ($data === null) {
            return $this->invalidCard($project);
        }

        model(CostModel::class)->update($cost->id, $data);

        return $this->projectBody($project, 'Cost updated.');
    }

    public function destroy(int $projectId, int $id): ResponseInterface
    {
        $project = $this->findProject($projectId);
        $cost    = $this->findInProject(CostModel::class, $id, $project);

        model(CostModel::class)->delete($cost->id);

        return $this->projectBody($project, 'Cost deleted.');
    }
}
