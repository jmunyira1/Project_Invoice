<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Client;
use App\Entities\Project;
use App\Models\ClientModel;
use App\Models\ProjectModel;
use CodeIgniter\HTTP\ResponseInterface;

class Projects extends BaseController
{
    public function index(): string
    {
        $projects = model(ProjectModel::class);
        $page     = $projects->withDeliverablesCount()
            ->where('organisation_id', $this->org()->id)
            ->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->paginate(20);
        BaseEntity::preload($page, 'client', ClientModel::class, 'client_id');

        return view('projects/index', [
            'projects'     => $page,
            'pager'        => $projects->pager,
            'statusCounts' => $projects->statusCounts($this->org()->id),
        ]);
    }

    public function create(): string
    {
        return view(is_htmx() ? 'projects/partials/form_modal' : 'projects/create', [
            'project'          => null,
            'clients'          => $this->clients(),
            'selectedClientId' => $this->request->getGet('client_id'),
        ]);
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated($this->rules());

        if ($data === null) {
            return $this->invalidForm('projects/partials/form_modal', [
                'project'          => null,
                'clients'          => $this->clients(),
                'selectedClientId' => null,
            ]);
        }

        $this->findOwned(ClientModel::class, (int) $data['client_id']);
        $data['status'] ??= 'draft';

        $id = model(ProjectModel::class)->insert($data + ['organisation_id' => $this->org()->id]);

        return $this->goTo(route('projects.show', $id), 'Project created.');
    }

    public function show(int $id): string
    {
        return view('projects/show', [
            'project'  => $this->findProject($id),
            'currency' => $this->org()->currency,
        ]);
    }

    public function edit(int $id): string
    {
        return view(is_htmx() ? 'projects/partials/form_modal' : 'projects/edit', [
            'project'          => $this->findProject($id),
            'clients'          => $this->clients(),
            'selectedClientId' => null,
        ]);
    }

    public function update(int $id): ResponseInterface|string
    {
        $project = $this->findProject($id);
        $data    = $this->validated($this->rules(statusRequired: true));

        if ($data === null) {
            return $this->invalidForm('projects/partials/form_modal', [
                'project'          => $project,
                'clients'          => $this->clients(),
                'selectedClientId' => null,
            ]);
        }

        $this->findOwned(ClientModel::class, (int) $data['client_id']);

        model(ProjectModel::class)->update($project->id, $data);

        return $this->goTo(route('projects.show', $project), 'Project updated.');
    }

    public function destroy(int $id): ResponseInterface
    {
        $project = $this->findProject($id);

        // The database deletes the project's records; its uploads are on disk.
        foreach ($project->files as $file) {
            if (is_file(private_path($file->path))) {
                unlink(private_path($file->path));
            }
        }

        model(ProjectModel::class)->delete($project->id);

        return redirect()->to(route('projects.index'))->with('success', 'Project deleted.');
    }

    public function updateStatus(int $id): ResponseInterface
    {
        $project = $this->findProject($id);
        $data    = $this->validated(['status' => 'required']);

        if ($data === null) {
            return $this->invalidCard($project);
        }

        if (! in_array($data['status'], $project->allowed_transitions, true)) {
            return $this->projectBody($project, "Cannot move project from [{$project->status}] to [{$data['status']}].", 'error');
        }

        model(ProjectModel::class)->update($project->id, ['status' => $data['status']]);

        return $this->projectBody($project, 'Project status updated.');
    }

    /**
     * @return array<string, array<string, string>|string>
     */
    private function rules(bool $statusRequired = false): array
    {
        return [
            'client_id'   => ['label' => 'Client', 'rules' => 'required|integer|is_not_unique[clients.id]'],
            'title'       => 'required|max_length[255]',
            'description' => 'permit_empty',
            'value'       => 'permit_empty|numeric|greater_than_equal_to[0]|less_than[10000000000000]',
            'status'      => ($statusRequired ? 'required' : 'permit_empty') . '|in_list[' . implode(',', Project::STATUSES) . ']',
            'due_date'    => ['label' => 'Due date', 'rules' => 'permit_empty|valid_date[Y-m-d]'],
        ];
    }

    /**
     * @return list<Client>
     */
    private function clients(): array
    {
        return model(ClientModel::class)->where('organisation_id', $this->org()->id)->orderBy('name')->findAll();
    }
}
