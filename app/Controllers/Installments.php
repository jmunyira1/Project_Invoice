<?php

namespace App\Controllers;

use App\Entities\Installment;
use App\Entities\Project;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use CodeIgniter\HTTP\ResponseInterface;

class Installments extends BaseController
{
    private const RULES = [
        'label'       => 'required|max_length[255]',
        'amount'      => 'required|numeric|greater_than_equal_to[0.01]|less_than[10000000000000]',
        'due_date'    => ['label' => 'Due date', 'rules' => 'permit_empty|valid_date[Y-m-d]'],
        'document_id' => ['label' => 'Invoice', 'rules' => 'permit_empty|integer|is_not_unique[documents.id]'],
    ];

    public function store(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);
        $data    = $this->validInstallment($project);

        if ($data === null) {
            return $this->invalidCard($project);
        }

        $installments = model(InstallmentModel::class);
        $last         = $installments->selectMax('sort_order')->where('project_id', $project->id)->asArray()->first();

        $id = $installments->insert($data + [
            'organisation_id' => $this->org()->id,
            'project_id'      => $project->id,
            'sort_order'      => (int) ($last['sort_order'] ?? 0) + 1,
        ]);

        /** @var Installment $installment */
        $installment = $installments->find($id);
        $installment->syncStatus();

        return $this->projectBody($project, "Installment “{$installment->label}” added.");
    }

    public function update(int $projectId, int $id): ResponseInterface
    {
        $project     = $this->findProject($projectId);
        $installment = $this->findInProject(InstallmentModel::class, $id, $project);
        $data        = $this->validInstallment($project);

        if ($data === null) {
            return $this->invalidCard($project);
        }

        model(InstallmentModel::class)->update($installment->id, $data);
        model(InstallmentModel::class)->find($installment->id)->syncStatus();

        return $this->projectBody($project, 'Installment updated.');
    }

    public function destroy(int $projectId, int $id): ResponseInterface
    {
        $project     = $this->findProject($projectId);
        $installment = $this->findInProject(InstallmentModel::class, $id, $project);

        // Keep its payments: they are still payments on the project.
        model(PaymentModel::class)->where('installment_id', $installment->id)->set('installment_id', null)->update();
        model(InstallmentModel::class)->delete($installment->id);

        return $this->projectBody($project, 'Installment removed.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function validInstallment(Project $project): ?array
    {
        $data = $this->validated(self::RULES);

        if (isset($data['document_id'])) {
            $this->findInProject(DocumentModel::class, (int) $data['document_id'], $project);
        }

        return $data;
    }
}
