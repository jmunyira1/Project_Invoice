<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Client;
use App\Entities\Project;
use App\Models\ClientModel;
use App\Models\DeliverableModel;
use App\Models\ProjectModel;
use CodeIgniter\HTTP\ResponseInterface;

class Clients extends BaseController
{
    private const RULES = [
        'name'    => 'required|max_length[255]',
        'email'   => 'permit_empty|valid_email|max_length[255]',
        'phone'   => 'permit_empty|max_length[50]',
        'kra_pin' => ['label' => 'KRA PIN', 'rules' => 'permit_empty|max_length[20]'],
        'address' => 'permit_empty|max_length[1000]',
    ];

    public function index(): string
    {
        $clients = model(ClientModel::class);

        return view('clients/index', [
            'clients' => $clients->withProjectsCount()
                ->where('organisation_id', $this->org()->id)->orderBy('name')->paginate(20),
            'pager' => $clients->pager,
        ]);
    }

    public function create(): string
    {
        return view(is_htmx() ? 'clients/partials/form_modal' : 'clients/create', ['client' => null]);
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated(self::RULES);

        if ($data === null) {
            return $this->invalidForm('clients/partials/form_modal', ['client' => null]);
        }

        $id = model(ClientModel::class)->insert($data + ['organisation_id' => $this->org()->id]);

        return $this->goTo(route('clients.show', $id), 'Client created successfully.');
    }

    public function show(int $id): string
    {
        $client   = $this->findClient($id);
        $projects = $client->projects;
        BaseEntity::preloadMany($projects, 'deliverables', DeliverableModel::class, 'project_id');
        $inStatus = static fn (string ...$statuses): int => count(array_filter(
            $projects,
            static fn (Project $p): bool => in_array($p->status, $statuses, true),
        ));

        return view('clients/show', [
            'client'    => $client,
            'currency'  => $this->org()->currency,
            'active'    => $inStatus('active', 'quoted'),
            'completed' => $inStatus('completed'),
        ]);
    }

    public function edit(int $id): string
    {
        return view(is_htmx() ? 'clients/partials/form_modal' : 'clients/edit', ['client' => $this->findClient($id)]);
    }

    public function update(int $id): ResponseInterface|string
    {
        $client = $this->findClient($id);
        $data   = $this->validated(self::RULES);

        if ($data === null) {
            return $this->invalidForm('clients/partials/form_modal', ['client' => $client]);
        }

        model(ClientModel::class)->update($client->id, $data);

        return $this->goTo(route('clients.show', $client), 'Client updated successfully.');
    }

    public function destroy(int $id): ResponseInterface
    {
        $client = $this->findClient($id);

        if (model(ProjectModel::class)->where('client_id', $client->id)->countAllResults() > 0) {
            return $this->goBack('Cannot delete a client that has projects. Delete the projects first.', 'error');
        }

        model(ClientModel::class)->delete($client->id);

        return redirect()->to(route('clients.index'))->with('success', 'Client deleted.');
    }

    private function findClient(int $id): Client
    {
        return $this->findOwned(ClientModel::class, $id);
    }
}
