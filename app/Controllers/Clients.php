<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Client;
use App\Libraries\ClientStatement;
use App\Libraries\DocumentPdf;
use App\Libraries\Period;
use App\Libraries\Settlement;
use App\Models\AccountModel;
use App\Models\ClientModel;
use App\Models\DeliverableModel;
use App\Models\DocumentModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use App\Models\SubscriptionModel;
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

    /**
     * How many documents and payments the client's page lists.
     */
    private const LATEST = 10;

    public function index(): string
    {
        $search  = trim((string) $this->request->getGet('q'));
        $clients = model(ClientModel::class);
        $clients->withProjectsCount()->where('organisation_id', $this->org()->id);

        if ($search !== '') {
            $clients->groupStart()->like('name', $search)->orLike('phone', $search)->orLike('email', $search)->groupEnd();
        }

        return view('clients/index', [
            'clients' => $clients->orderBy('name')->paginate(20),
            'pager'   => $clients->pager,
            'search'  => $search,
            'owed'    => model(DocumentModel::class)->owedByClient($this->org()->id),
            'credit'  => Settlement::creditByClient($this->org()->id),
        ]);
    }

    public function create(): string
    {
        return $this->clientForm();
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated(self::RULES);

        if ($data === null) {
            return $this->again(fn () => $this->clientForm());
        }

        $id = model(ClientModel::class)->insert($data + ['organisation_id' => $this->org()->id]);

        return $this->goTo(route('clients.show', $id), 'Client created successfully.');
    }

    public function show(int $id): string
    {
        $client   = $this->findClient($id);
        $projects = $client->projects;
        BaseEntity::preloadMany($projects, 'deliverables', DeliverableModel::class, 'project_id');

        $documents = model(DocumentModel::class)->where('client_id', $client->id)
            ->orderBy('issue_date', 'DESC')->orderBy('id', 'DESC')->findAll(self::LATEST);
        Documents::preloadForList($documents);

        $payments = model(PaymentModel::class)->withInvoiceNumbers()->where('payments.client_id', $client->id)->where('payments.voided_at', null)
            ->orderBy('payments.paid_on', 'DESC')->orderBy('payments.id', 'DESC')->findAll(self::LATEST);
        BaseEntity::preload($payments, 'account', AccountModel::class, 'account_id');

        $unpaid = model(DocumentModel::class)->unpaid($this->org()->id)->where('documents.client_id', $client->id)->findAll();

        return view('clients/show', [
            'client'        => $client,
            'projects'      => $projects,
            'documents'     => $documents,
            'payments'      => $payments,
            'subscriptions' => model(SubscriptionModel::class)->where('client_id', $client->id)->where('status !=', 'ended')->orderBy('next_on')->findAll(),
            'owed'          => array_sum(array_map(static fn ($d): float => $d->owed, $unpaid)),
            'overdue'       => array_sum(array_map(static fn ($d): float => is_past($d->due_date) ? $d->owed : 0.0, $unpaid)),
            'credit'        => Settlement::creditByClient($this->org()->id, $client->id)[$client->id] ?? 0.0,
        ]);
    }

    /**
     * What was invoiced and paid in a period, with the running balance.
     */
    public function statement(int $id): string
    {
        $client = $this->findClient($id);
        $period = Period::fromRequest('this_year');

        return view('clients/statement', [
            'client'    => $client,
            'period'    => $period,
            'statement' => new ClientStatement($client, $period->from, $period->to),
        ]);
    }

    public function statementPdf(int $id): ResponseInterface
    {
        $period   = Period::fromRequest('this_year');
        $document = (new ClientStatement($this->findClient($id), $period->from, $period->to))->document($this->org());

        return DocumentPdf::respond($this->response, $document, (bool) $this->request->getGet('download'));
    }

    public function edit(int $id): string
    {
        return $this->clientForm($this->findClient($id));
    }

    public function update(int $id): ResponseInterface|string
    {
        $client = $this->findClient($id);
        $data   = $this->validated(self::RULES);

        if ($data === null) {
            return $this->again(fn () => $this->clientForm($client));
        }

        model(ClientModel::class)->update($client->id, $data);

        return $this->goTo(route('clients.show', $client), 'Client updated successfully.');
    }

    public function destroy(int $id): ResponseInterface
    {
        $client = $this->findClient($id);
        $has    = static fn (string $model): bool => model($model)->where('client_id', $client->id)->countAllResults() > 0;

        if ($has(ProjectModel::class)) {
            return $this->goBack('Cannot delete a client that has projects. Delete the projects first.', 'error');
        }
        if ($has(DocumentModel::class) || $has(PaymentModel::class) || $has(SubscriptionModel::class)) {
            return $this->goBack('This client has documents, payments or repeat services, which must stay in your records.', 'error');
        }

        model(ClientModel::class)->delete($client->id);

        return redirect()->to(route('clients.index'))->with('success', 'Client deleted.');
    }

    private function clientForm(?Client $client = null): string
    {
        return $this->form('clients/_form', [
            'title'  => $client === null ? 'New Client' : "Edit {$client->name}",
            'action' => $client === null ? route('clients.store') : route('clients.update', $client),
            'method' => $client === null ? 'POST' : 'PATCH',
            'icon'   => $client === null ? 'person-plus' : 'person-gear',
        ], ['client' => $client]);
    }

    private function findClient(int $id): Client
    {
        return $this->findOwned(ClientModel::class, $id);
    }
}
