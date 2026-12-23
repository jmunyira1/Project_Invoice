<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Project;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use CodeIgniter\HTTP\ResponseInterface;

class Projects extends BaseController
{
    public function index(): string
    {
        $search   = trim((string) $this->request->getGet('q'));
        $status   = (string) $this->request->getGet('status');
        $projects = model(ProjectModel::class);
        $projects->withDeliverablesCount()->where('projects.organisation_id', $this->org()->id);

        if (in_array($status, Project::STATUSES, true)) {
            $projects->where('projects.status', $status);
        }
        if ($search !== '') {
            $org = $this->org()->id;
            $projects->groupStart()->like('projects.title', $search)
                ->orWhereIn('projects.client_id', static fn ($b) => $b->select('id')->from('clients')->where('organisation_id', $org)->like('name', $search))
                ->groupEnd();
        }

        $page = $projects->orderBy('projects.created_at', 'DESC')->orderBy('projects.id', 'DESC')->paginate(20);
        BaseEntity::preload($page, 'client', ClientModel::class, 'client_id');

        return view('projects/index', [
            'search'       => $search,
            'status'       => $status,
            'projects'     => $page,
            'pager'        => $projects->pager,
            'statusCounts' => $projects->statusCounts($this->org()->id),
        ]);
    }

    public function create(): string
    {
        return $this->projectForm();
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated($this->rules());

        if ($data === null) {
            return $this->again(fn () => $this->projectForm());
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
        return $this->projectForm($this->findProject($id));
    }

    public function update(int $id): ResponseInterface|string
    {
        $project = $this->findProject($id);
        $data    = $this->validated($this->rules(statusRequired: true));

        if ($data === null) {
            return $this->again(fn () => $this->projectForm($project));
        }

        $this->findOwned(ClientModel::class, (int) $data['client_id']);

        model(ProjectModel::class)->update($project->id, $data);

        return $this->goTo(route('projects.show', $project), 'Project updated.');
    }

    public function destroy(int $id): ResponseInterface
    {
        $project = $this->findProject($id);
        $sent    = model(DocumentModel::class)->where('project_id', $project->id)->where('sent_at IS NOT NULL')->countAllResults();
        $has     = static fn (string $model): bool => model($model)->where('project_id', $project->id)->countAllResults() > 0;

        if ($sent > 0 || $has(PaymentModel::class) || $has(ExpenseModel::class)) {
            return $this->goBack('This project has sent documents, payments or expenses, which must stay in your records. Cancel the project instead.', 'error');
        }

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
            'description' => 'permit_empty|max_length[10000]',
            'value'       => ['label' => 'Agreed price', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'status'      => ($statusRequired ? 'required' : 'permit_empty') . '|in_list[' . implode(',', Project::STATUSES) . ']',
            'due_date'    => ['label' => 'Due date', 'rules' => 'permit_empty|sensible_date'],
        ];
    }

    private function projectForm(?Project $project = null): string
    {
        $clients = model(ClientModel::class)->where('organisation_id', $this->org()->id)->orderBy('name')->findAll();

        return $this->form('projects/_form', [
            'title'  => $project === null ? 'New Project' : "Edit {$project->title}",
            'action' => $project === null ? route('projects.store') : route('projects.update', $project),
            'method' => $project === null ? 'POST' : 'PATCH',
            'icon'   => 'kanban',
        ], [
            'project'  => $project,
            'clientId' => $project->client_id ?? $this->request->getGet('client_id'),
            'clients'  => array_combine(array_column($clients, 'id'), array_column($clients, 'name')),
        ]);
    }
}
