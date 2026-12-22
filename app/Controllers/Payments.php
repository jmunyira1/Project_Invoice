<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Document;
use App\Entities\Payment;
use App\Entities\Project;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use App\Models\TemplateModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

class Payments extends BaseController
{
    public function index(): string
    {
        $org      = $this->org();
        $model    = model(PaymentModel::class);
        $payments = $model->where('organisation_id', $org->id)
            ->orderBy('paid_on', 'DESC')->orderBy('id', 'DESC')->paginate(25);
        $pager = $model->pager;

        BaseEntity::preload($payments, 'project', ProjectModel::class, 'project_id');
        BaseEntity::preload($payments, 'document', DocumentModel::class, 'document_id');
        BaseEntity::preload(array_filter(array_map(static fn (Payment $p) => $p->project, $payments)), 'client', ClientModel::class, 'client_id');

        $month = Time::now()->format('Y-m-01');
        $total = $model->selectSum('amount')->where('organisation_id', $org->id)
            ->where('paid_on >=', $month)
            ->where('paid_on <', Time::parse($month)->addMonths(1)->toDateString())
            ->asArray()->first();

        return view('payments/index', [
            'payments'       => $payments,
            'pager'          => $pager,
            'totalThisMonth' => (float) ($total['amount'] ?? 0),
            'currency'       => $org->currency,
        ]);
    }

    public function create(): string
    {
        $org      = $this->org();
        $projects = model(ProjectModel::class)->where('organisation_id', $org->id)
            ->where('status !=', 'cancelled')->orderBy('title')->findAll();
        BaseEntity::preload($projects, 'client', ClientModel::class, 'client_id');

        $selected  = $this->request->getGet('project_id');
        $project   = $selected ? $this->findProject((int) $selected) : null;
        $documents = $project === null ? [] : model(DocumentModel::class)
            ->where('project_id', $project->id)->whereIn('type', ['invoice', 'quote'])->orderBy('id')->findAll();

        return view('payments/create', [
            'projects'          => $projects,
            'selectedProjectId' => $selected,
            'documents'         => $documents,
            'installments'      => $project?->installments ?? [],
            'currency'          => $org->currency,
        ]);
    }

    public function store(): ResponseInterface
    {
        $projectId = (int) (request_data()['project_id'] ?? 0);
        $project   = $projectId > 0 ? $this->findProject($projectId) : null;

        $data = $this->validated([
            'project_id'       => ['label' => 'Project', 'rules' => 'required|integer'],
            'document_id'      => ['label' => 'Invoice', 'rules' => 'permit_empty|integer|is_not_unique[documents.id]'],
            'installment_id'   => ['label' => 'Installment', 'rules' => 'permit_empty|integer|is_not_unique[installments.id]'],
            'kind'             => ['label' => 'Payment type', 'rules' => 'required|in_list[' . implode(',', array_keys(Payment::KINDS)) . ']'],
            'amount'           => 'required|numeric|greater_than_equal_to[0.01]|less_than[10000000000000]',
            'method'           => 'required|in_list[' . implode(',', array_keys(Payment::METHODS)) . ']',
            'reference'        => 'permit_empty|max_length[100]',
            'paid_on'          => ['label' => 'Date', 'rules' => 'required|valid_date[Y-m-d]'],
            'notes'            => 'permit_empty',
            'generate_receipt' => 'boolish',
        ]);

        if ($data === null || $project === null) {
            return $project === null ? redirect()->back()->withInput() : $this->invalidCard($project);
        }

        if (isset($data['document_id'])) {
            $this->findOwned(DocumentModel::class, (int) $data['document_id']);
        }

        $installment = isset($data['installment_id'])
            ? $this->findInProject(InstallmentModel::class, (int) $data['installment_id'], $project)
            : null;

        $withReceipt = filter_var($data['generate_receipt'] ?? false, FILTER_VALIDATE_BOOL);
        unset($data['generate_receipt']);

        $db = db_connect();
        $db->transStart();
        $payments = model(PaymentModel::class);
        $payment  = $payments->find($payments->insert($data + ['organisation_id' => $this->org()->id]));
        $installment?->syncStatus();
        $receipt = $withReceipt ? $this->createReceipt($project, $payment) : null;
        $db->transComplete();

        if ($receipt !== null) {
            return $this->goTo(route('documents.show', $receipt), "Payment recorded. Receipt {$receipt->number} generated.");
        }

        if (is_htmx()) {
            return $this->projectBody($project, 'Payment recorded successfully.');
        }

        return redirect()->to(route('projects.show', $project))->with('success', 'Payment recorded successfully.');
    }

    public function destroy(int $id): ResponseInterface
    {
        $payment     = $this->findOwned(PaymentModel::class, $id);
        $installment = $payment->installment;

        model(PaymentModel::class)->delete($payment->id);
        $installment?->syncStatus();

        return redirect()->to(route('projects.show', $payment->project_id))->with('success', 'Payment deleted.');
    }

    private function createReceipt(Project $project, Payment $payment): Document
    {
        $org       = $this->org();
        $documents = model(DocumentModel::class);

        return $documents->find($documents->insert([
            'organisation_id' => $org->id,
            'project_id'      => $project->id,
            'payment_id'      => $payment->id,
            'template_id'     => $org->default_template_id ?? model(TemplateModel::class)->orderBy('slug')->first()->id,
            'type'            => 'receipt',
            'number'          => $org->nextDocumentNumber('receipt'),
            'issue_date'      => $payment->paid_on->toDateString(),
            'sent_at'         => Time::now()->toDateTimeString(), // a receipt is issued the moment it is created
        ]));
    }
}
