<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Document;
use App\Entities\Project;
use App\Models\ClientModel;
use App\Models\DocumentLineModel;
use App\Models\DocumentModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use App\Models\TemplateModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

class Documents extends BaseController
{
    public function index(): string
    {
        $model     = model(DocumentModel::class);
        $documents = $model->where('organisation_id', $this->org()->id)
            ->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->paginate(25);

        BaseEntity::preload($documents, 'project', ProjectModel::class, 'project_id');
        BaseEntity::preload(array_filter(array_map(static fn (Document $d) => $d->project, $documents)), 'client', ClientModel::class, 'client_id');
        BaseEntity::preloadMany($documents, 'lines', DocumentLineModel::class, 'document_id', 'sort_order');
        BaseEntity::preloadMany($documents, 'payments', PaymentModel::class, 'document_id');
        BaseEntity::preload($documents, 'payment', PaymentModel::class, 'payment_id');

        return view('documents/index', [
            'documents' => $documents,
            'pager'     => $model->pager,
            'currency'  => $this->org()->currency,
        ]);
    }

    public function create(): string
    {
        return view(is_htmx() ? 'documents/partials/form_modal' : 'documents/create', $this->formData());
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated([
            'project_id'  => ['label' => 'Project', 'rules' => 'required|integer|is_not_unique[projects.id]'],
            'template_id' => ['label' => 'Template', 'rules' => 'required|integer|is_not_unique[templates.id]'],
            'type'        => 'required|in_list[' . implode(',', array_keys(Document::TYPES)) . ']',
            'issue_date'  => ['label' => 'Issue date', 'rules' => 'required|valid_date[Y-m-d]'],
            'due_date'    => ['label' => 'Due date', 'rules' => 'permit_empty|valid_date[Y-m-d]|date_on_or_after[issue_date]'],
            'notes'       => 'permit_empty',
        ]);

        if ($data === null) {
            return $this->invalidForm('documents/partials/form_modal', $this->formData());
        }

        $org       = $this->org();
        $project   = $this->findProject((int) $data['project_id']);
        $documents = model(DocumentModel::class);
        $db        = db_connect();

        $db->transStart();
        $id = $documents->insert($data + [
            'organisation_id' => $org->id,
            'number'          => $org->nextDocumentNumber($data['type']),
        ]);
        $this->copyDeliverables($project, $id);
        $db->transComplete();

        $document = $documents->find($id);

        return $this->goTo(route('documents.show', $document), "{$document->type_label} {$document->number} created.");
    }

    public function show(int $id): string
    {
        return view('documents/show', [
            'document' => $this->findDocument($id),
            'org'      => $this->org(),
            'currency' => $this->org()->currency,
        ]);
    }

    public function destroy(int $id): ResponseInterface
    {
        model(DocumentModel::class)->delete($this->findDocument($id)->id);

        return redirect()->to(route('documents.index'))->with('success', 'Document deleted.');
    }

    public function markSent(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);

        model(DocumentModel::class)->update($document->id, ['sent_at' => Time::now()->toDateTimeString()]);

        return $this->goBack('Document marked as sent.');
    }

    /**
     * The PDF, drawn on request and never stored: ?download=1 saves it,
     * otherwise it opens in the page.
     */
    public function pdf(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);
        $class    = $document->template->getPdfClass();

        if (! class_exists($class)) {
            return $this->goBack("PDF template class [{$class}] not found.", 'error');
        }

        $pdf         = (new $class($document, $this->org()))->generate();
        $disposition = $this->request->getGet('download') ? 'attachment' : 'inline';

        return $this->response
            ->setContentType('application/pdf', '')
            ->setHeader('Content-Disposition', $disposition . '; filename="' . $document->number . '.pdf"')
            ->setBody($pdf);
    }

    private function findDocument(int $id): Document
    {
        return $this->findOwned(DocumentModel::class, $id);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        $org      = $this->org();
        $projects = model(ProjectModel::class)->where('organisation_id', $org->id)->orderBy('title')->findAll();
        BaseEntity::preload($projects, 'client', ClientModel::class, 'client_id');

        return [
            'projects'          => $projects,
            'templates'         => model(TemplateModel::class)->orderBy('id')->findAll(),
            'selectedProjectId' => $this->request->getGet('project_id'),
            'defaultTemplateId' => $org->default_template_id,
        ];
    }

    /**
     * A document keeps its own copy of the project's deliverables, so later
     * changes to the project do not change documents already issued.
     */
    private function copyDeliverables(Project $project, int $documentId): void
    {
        $org  = $this->org();
        $rows = [];

        foreach ($project->deliverables as $i => $d) {
            $rows[] = [
                'document_id' => $documentId,
                'name'        => $d->name,
                'description' => $d->description,
                'quantity'    => $d->quantity,
                'unit_price'  => $d->unit_price,
                'total_price' => $d->total_price,
                'tax_rate'    => $org->effectiveTaxRate($d->tax_rate),
                'sort_order'  => $i,
            ];
        }

        if ($rows !== []) {
            model(DocumentLineModel::class)->insertBatch($rows);
        }
    }
}
