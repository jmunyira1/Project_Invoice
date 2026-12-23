<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Document;
use App\Entities\DocumentLine;
use App\Entities\Installment;
use App\Entities\Project;
use App\Libraries\DocumentPdf;
use App\Libraries\DocumentWriter;
use App\Libraries\Money;
use App\Libraries\ProjectBilling;
use App\Libraries\Settlement;
use App\Models\ClientModel;
use App\Models\DocumentLineModel;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\ItemModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use App\Models\TemplateModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Quotes, invoices, delivery notes and receipts.
 *
 * A draft can be changed and deleted. Once it is sent it stays as the client
 * has it: a mistake is cancelled, with a corrected copy if need be.
 */
class Documents extends BaseController
{
    /**
     * What can be written by hand. Receipts come from payments, and statements
     * from the client's page.
     */
    private const WRITABLE = ['invoice', 'quote', 'delivery_note'];

    public function index(): string
    {
        $org      = $this->org();
        $search   = trim((string) $this->request->getGet('q'));
        $type     = (string) $this->request->getGet('type');
        $status   = (string) $this->request->getGet('status');
        $matching = static function () use ($org, $search, $type, $status): DocumentModel {
            $model = model(DocumentModel::class, false);
            $model->withStatus($status)->where('documents.organisation_id', $org->id);

            if (isset(Document::TYPES[$type])) {
                $model->where('documents.type', $type);
            }
            if ($search !== '') {
                $model->groupStart()->like('documents.number', $search)->orLike('documents.etims_number', $search)
                    ->orWhereIn('documents.client_id', static fn ($b) => $b->select('id')->from('clients')->where('organisation_id', $org->id)->like('name', $search))
                    ->orWhereIn('documents.project_id', static fn ($b) => $b->select('id')->from('projects')->where('organisation_id', $org->id)->like('title', $search))
                    ->groupEnd();
            }

            return $model;
        };

        $owed = in_array($status, ['unpaid', 'overdue'], true)
            ? (float) $matching()->builder()->select('SUM(' . DocumentModel::TOTAL . ' - ' . DocumentModel::PAID . ') AS owed', false)->get()->getRow()->owed
            : null;

        $model     = $matching();
        $documents = $model->orderBy('documents.issue_date', 'DESC')->orderBy('documents.id', 'DESC')->paginate(30);
        self::preloadForList($documents);

        return view('documents/index', [
            'documents' => $documents,
            'pager'     => $model->pager,
            'search'    => $search,
            'type'      => $type,
            'status'    => $status,
            'owed'      => $owed,
            'statuses'  => array_diff_key(DocumentModel::STATUSES, $org->etims_enabled ? [] : ['no_etims' => '']),
        ]);
    }

    /**
     * @param list<Document> $documents
     */
    public static function preloadForList(array $documents): void
    {
        BaseEntity::preload($documents, 'client', ClientModel::class, 'client_id');
        BaseEntity::preload($documents, 'project', ProjectModel::class, 'project_id');
        BaseEntity::preload($documents, 'payment', PaymentModel::class, 'payment_id');
        BaseEntity::preloadMany($documents, 'lines', DocumentLineModel::class, 'document_id', 'sort_order');
        BaseEntity::preloadMany($documents, 'allocations', \App\Models\PaymentAllocationModel::class, 'document_id');
    }

    public function show(int $id): string
    {
        $document = $this->findDocument($id);

        return view('documents/show', [
            'document' => $document,
            'credit'   => $document->type === 'invoice' && ! $document->is_draft && $document->balance > 0
                ? (new Settlement())->creditFor($document, anyProject: true) : 0.0,
            'copies' => model(DocumentModel::class)->where('source_id', $document->id)->orderBy('id')->findAll(),
        ]);
    }

    /**
     * The PDF, drawn on request and never stored: ?download=1 saves it,
     * otherwise it opens in the page. ?final=1 gives a draft as it will be
     * once it is sent.
     */
    public function pdf(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);

        if ($document->is_draft && $this->request->getGet('final')) {
            $document = (new DocumentWriter($this->org()))->asSent($document);
        }

        return DocumentPdf::respond($this->response, $document, (bool) $this->request->getGet('download'));
    }

    // ── Writing ────────────────────────────────────────────────────

    /**
     * ?type=invoice|quote|delivery_note, and maybe ?client_id= or
     * ?project_id= with what to put on it (see linesForProject()).
     */
    public function create(): string
    {
        $type    = (string) $this->request->getGet('type');
        $type    = in_array($type, self::WRITABLE, true) ? $type : 'invoice';
        $project = (int) $this->request->getGet('project_id');
        $project = $project > 0 ? $this->findProject($project) : null;
        $client  = (int) $this->request->getGet('client_id');
        $today   = Time::today()->toDateString();

        return $this->editor([
            'type'           => $type,
            'client_id'      => $project->client_id ?? ($client > 0 ? $this->findOwned(ClientModel::class, $client)->id : null),
            'project_id'     => $project?->id,
            'installment_id' => $this->installment($project)?->id,
            'template_id'    => $this->org()->templateId(),
            'issue_date'     => $today,
            'due_date'       => $this->org()->dueDate($type, $today),
            'notes'          => $type === 'invoice' ? $this->org()->invoice_notes : null,
        ], $project === null ? [] : $this->linesForProject($project, $type));
    }

    /**
     * What to invoice of a project: everything, a deposit, an installment ...
     */
    public function chooseForProject(int $projectId): string
    {
        return view('documents/_choose', ['project' => $this->findProject($projectId)]);
    }

    public function store(): ResponseInterface
    {
        $type  = (string) (request_data()['type'] ?? '');
        $valid = $this->validDocument(in_array($type, self::WRITABLE, true) ? $type : 'invoice');

        if ($valid === null) {
            return redirect()->back()->withInput();
        }

        [$data, $lines] = $valid;
        $installmentId  = $data['installment_id'] ?? null;
        unset($data['installment_id']);

        $db = db_connect();
        $db->transStart();
        $document = (new DocumentWriter($this->org()))->create($this->withClient($data), $lines);

        if ($installmentId !== null) {
            model(InstallmentModel::class)->update($installmentId, ['document_id' => $document->id]);
        }
        $db->transComplete();

        return redirect()->to(route('documents.show', $document))
            ->with('success', "{$document->type_label} {$document->number} is saved as a draft. Check it, and send it when it is ready.");
    }

    public function edit(int $id): ResponseInterface|string
    {
        $document = $this->findDocument($id);

        if (! $document->is_draft) {
            return $this->notADraft($document);
        }

        $lines    = array_filter($document->lines, static fn (DocumentLine $l): bool => ! $l->is_discount);
        $discount = -array_sum(array_map(static fn (DocumentLine $l): float => $l->is_discount ? $l->total_price : 0.0, $document->lines));

        return $this->editor($document->toRawArray() + ['discount' => $discount ?: null], array_values(array_map(
            static fn (DocumentLine $l): array => $l->toRawArray(),
            $lines,
        )), $document);
    }

    public function update(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);

        if (! $document->is_draft) {
            return $this->notADraft($document);
        }

        $valid = $this->validDocument($document->type);

        if ($valid === null) {
            return redirect()->back()->withInput();
        }

        [$data, $lines] = $valid;
        unset($data['installment_id']);
        (new DocumentWriter($this->org()))->update($document, $this->withClient($data), $lines);

        return redirect()->to(route('documents.show', $document))->with('success', "{$document->type_label} {$document->number} saved.");
    }

    public function destroy(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);

        if (! $document->is_draft) {
            return $this->notADraft($document);
        }

        model(DocumentModel::class)->delete($document->id);

        return redirect()->to(route('documents.index'))->with('success', "Draft {$document->number} deleted.");
    }

    // ── What happens after that ────────────────────────────────────

    public function cancel(int $id): string
    {
        $document = $this->findDocument($id);

        return $this->cancelForm("Cancel {$document->type_label} {$document->number}", route('documents.cancel.save', $document), match (true) {
            $document->type === 'receipt'  => 'The receipt no longer counts. The payment itself stays.',
            $document->type !== 'invoice'  => 'It no longer counts. Tell your client if they already have it.',
            $document->total_paid > 0      => 'Your client does not have to pay it any more. The ' . money($document->total_paid) . ' already paid stays as their credit, for the next invoice or to give back.',
            default                        => 'Your client does not have to pay it any more.',
        } . ($document->etims_number === null ? '' : ' It has an eTIMS number, so also make a credit note in eTIMS.'));
    }

    public function saveCancel(int $id): ResponseInterface|string
    {
        $document = $this->findDocument($id);
        $reason   = $this->cancelReason();

        if ($reason === null) {
            return $this->again(fn () => $this->cancel($id));
        }

        if ($document->voided_at === null) {
            (new Settlement())->cancelDocument($document, $reason);
        }

        return $this->saved("{$document->type_label} {$document->number} cancelled.", route('documents.show', $document));
    }

    /**
     * A new draft with the same lines: an invoice from a quote, a delivery
     * note from an invoice, or a corrected copy.
     */
    public function copy(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);
        $type     = (string) (request_data()['type'] ?? $document->type);

        if (! in_array($type, self::WRITABLE, true) || ! in_array($document->type, self::WRITABLE, true)) {
            return $this->goBack('That cannot be made from this document.', 'error');
        }

        $writer = new DocumentWriter($this->org());

        if ($document->type === 'quote' && $type === 'invoice' && $document->voided_at === null) {
            $writer->send($document); // they accepted it, so they have it
            $writer->answer($document, true);
        }

        $copy = $writer->copy($document, $type);

        return redirect()->to(route('documents.show', $copy))
            ->with('success', "{$copy->type_label} {$copy->number} is made as a draft. Check it, and send it when it is ready.");
    }

    /**
     * The client's answer to a quote: yes, no, or none yet.
     */
    public function answer(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);
        $answer   = (string) (request_data()['accepted'] ?? '');

        if ($document->type !== 'quote' || $document->voided_at !== null) {
            return $this->goBack('Only a quote can be accepted.', 'error');
        }

        $writer = new DocumentWriter($this->org());
        $writer->send($document);
        $writer->answer($document, $answer === '' ? null : $answer === '1');

        return $this->goBack(match ($answer) {
            '1'     => 'Quote accepted. You can make the invoice now.',
            ''      => 'The quote waits for an answer again.',
            default => 'Quote declined.',
        });
    }

    /**
     * Pay an invoice with what the client paid too much or in advance.
     */
    public function useCredit(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);

        if ($document->type !== 'invoice' || $document->is_draft || $document->voided_at !== null) {
            return $this->goBack('Only a sent invoice can be paid.', 'error');
        }

        $used = (new Settlement())->useCredit($document, anyProject: true);

        return $this->goBack($used > 0 ? money($used) . ' of their credit is used for this invoice.' : 'There is no credit to use.', $used > 0 ? 'success' : 'error');
    }

    public function etims(int $id): string
    {
        $document = $this->findDocument($id);

        return $this->form('documents/_etims_form', [
            'title'  => 'KRA (eTIMS) Invoice Number',
            'action' => route('documents.etims.save', $document),
            'icon'   => 'patch-check',
        ], ['document' => $document]);
    }

    public function saveEtims(int $id): ResponseInterface|string
    {
        $document = $this->findDocument($id);
        $data     = $this->validated([
            'etims_number' => ['label' => 'eTIMS number', 'rules' => 'permit_empty|max_length[100]'],
            'etims_link'   => ['label' => 'Link', 'rules' => 'permit_empty|valid_url_strict[https]|max_length[500]', 'errors' => ['valid_url_strict' => 'The link must start with https://']],
        ]);

        if ($data === null) {
            return $this->again(fn () => $this->etims($id));
        }

        model(DocumentModel::class)->update($document->id, $data);

        return $this->saved('eTIMS number saved.', route('documents.show', $document));
    }

    // ── The parts ──────────────────────────────────────────────────

    private function findDocument(int $id): Document
    {
        return $this->findOwned(DocumentModel::class, $id);
    }

    private function notADraft(Document $document): ResponseInterface
    {
        return redirect()->to(route('documents.show', $document))
            ->with('error', "{$document->type_label} {$document->number} is already sent, so it cannot be changed or deleted. Cancel it, and make a corrected copy.");
    }

    /**
     * What to put on a document for a project: ?part=
     * - all:         the whole project
     * - rest:        what was not invoiced yet (the default for an invoice)
     * - percent:     ?value= percent of the price
     * - amount:      ?value= before VAT
     * - installment: ?installment_id=
     *
     * @return list<array<string, mixed>>
     */
    private function linesForProject(Project $project, string $type): array
    {
        $billing = new ProjectBilling($project);
        $part    = (string) $this->request->getGet('part');
        $value   = (float) $this->request->getGet('value');
        $first   = $project->invoices === [];

        if ($type !== 'invoice' || $part === 'all') {
            $lines = $billing->whole();

            return $type === 'delivery_note'
                ? array_values(array_map(static fn (array $l): array => ['unit_price' => 0] + $l, array_filter($lines, static fn (array $l): bool => $l['unit_price'] >= 0)))
                : $lines;
        }

        $installment = $this->installment($project);

        return match (true) {
            $installment !== null                               => $billing->installment($installment),
            $part === 'percent' && $value > 0 && $value <= 100  => $billing->part(round($project->total_value * $value / 100, 2), ($first ? 'Deposit' : 'Part payment') . ' (' . plain_number($value) . '%)'),
            $part === 'amount' && $value > 0                    => $billing->part(round($value, 2), $first ? 'Deposit' : 'Part payment'),
            default                                             => $billing->rest(),
        };
    }

    private function installment(?Project $project): ?Installment
    {
        $id = (int) $this->request->getGet('installment_id');

        return $id > 0 && $project !== null ? $this->findInProject(InstallmentModel::class, $id, $project) : null;
    }

    /**
     * The page to write a document on.
     *
     * @param array<string, mixed>       $values
     * @param list<array<string, mixed>> $lines
     */
    private function editor(array $values, array $lines, ?Document $document = null): string
    {
        $org      = $this->org();
        $clients  = model(ClientModel::class)->select('id, name')->where('organisation_id', $org->id)->orderBy('name')->asArray()->findAll();
        $projects = model(ProjectModel::class)->select('id, title, client_id')->where('organisation_id', $org->id)->groupStart()
            ->where('status !=', 'cancelled')->orWhere('id', $values['project_id'] ?? 0)->groupEnd()->orderBy('title')->asArray()->findAll();
        $items = model(ItemModel::class)->where('organisation_id', $org->id)->orderBy('name')->asArray()->findAll();

        return view('documents/editor', [
            'document'  => $document,
            'type'      => $values['type'],
            'values'    => $values,
            'lines'     => field_value('lines', $lines),
            'clients'   => $clients,
            'projects'  => $projects,
            'items'     => $items,
            'templates' => array_column(model(TemplateModel::class)->orderBy('id')->asArray()->findAll(), 'name', 'id'),
        ]);
    }

    /**
     * The document's own fields and its lines, or null when the form has
     * mistakes.
     *
     * @return array{array<string, mixed>, list<array<string, mixed>>}|null
     */
    private function validDocument(string $type): ?array
    {
        $data = $this->validated([
            'client_id'      => ['label' => 'Client', 'rules' => 'required|max_length[20]'],
            'client_name'    => ['label' => 'Client name', 'rules' => 'permit_empty|max_length[255]'],
            'client_phone'   => ['label' => 'Client phone', 'rules' => 'permit_empty|max_length[50]'],
            'client_email'   => ['label' => 'Client email', 'rules' => 'permit_empty|valid_email|max_length[255]'],
            'project_id'     => ['label' => 'Project', 'rules' => 'permit_empty|integer'],
            'installment_id' => ['label' => 'Installment', 'rules' => 'permit_empty|integer'],
            'template_id'    => ['label' => 'Design', 'rules' => 'required|integer|is_not_unique[templates.id]'],
            'issue_date'     => ['label' => 'Date', 'rules' => 'required|sensible_date'],
            'due_date'       => ['label' => $type === 'quote' ? 'Valid until' : 'Due date', 'rules' => 'permit_empty|sensible_date|date_on_or_after[issue_date]'],
            'notes'          => 'permit_empty|max_length[5000]',
            'discount'       => ['label' => 'Discount', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'discount_type'  => 'permit_empty|in_list[amount,percent]',
        ]);

        if ($data === null) {
            return null;
        }

        // Another organisation's client or project is refused.
        $new     = $data['client_id'] === 'new';
        $client  = $new ? null : $this->findOwned(ClientModel::class, (int) $data['client_id']);
        $project = isset($data['project_id']) ? $this->findProject((int) $data['project_id']) : null;
        $lines   = $this->validLines(request_data()['lines'] ?? null, $type);

        if ($new && ! isset($data['client_name'])) {
            $this->validator->setError('client_name', 'Enter the name of the new client.');
        }
        if ($project !== null && $project->client_id !== $client?->id) {
            $this->validator->setError('project_id', 'That project is another client’s.');
        }
        if (isset($data['installment_id']) && ($project === null || $this->findInProject(InstallmentModel::class, (int) $data['installment_id'], $project) === null)) {
            $this->validator->setError('installment_id', 'That installment is of another project.');
        }

        // ── Discount ──
        $net      = array_sum(array_map(static fn (array $l): float => round($l['quantity'] * $l['unit_price'], 2), $lines));
        $discount = (float) ($data['discount'] ?? 0);
        $discount = ($data['discount_type'] ?? 'amount') === 'percent' ? round($net * $discount / 100, 2) : $discount;

        if ($discount > 0 && $discount > $net) {
            $this->validator->setError('discount', 'The discount is more than the total.');
        } elseif ($net < 0) {
            $this->validator->setError('lines', 'The total cannot be below zero.');
        }

        if ($this->validator->getErrors() !== []) {
            return null;
        }

        unset($data['discount'], $data['discount_type']);

        return [['type' => $type] + $data, [...$lines, ...($type === 'delivery_note' ? [] : $this->discountLines($lines, $discount))]];
    }

    /**
     * The lines as submitted, without the empty ones. Mistakes are added to
     * the form's errors.
     *
     * @return list<array<string, mixed>>
     */
    private function validLines(mixed $submitted, string $type): array
    {
        $own   = array_column(model(ItemModel::class)->select('id')->where('organisation_id', $this->org()->id)->asArray()->findAll(), 'id');
        $lines = $errors = [];
        $n     = 0;

        foreach (is_array($submitted) ? $submitted : [] as $line) {
            $line = array_map(static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '', is_array($line) ? $line : []);
            $line += array_fill_keys(['name', 'description', 'quantity', 'unit_price', 'unit_cost', 'tax_rate', 'item_id', 'subscription_id'], '');

            if ($line['name'] === '' && (float) $line['unit_price'] == 0) {
                continue;
            }

            $n++;
            if ($type === 'delivery_note') {
                $line['unit_price'] = '0';
            }

            $wrong = match (true) {
                $line['name'] === ''                                                                    => 'say what it is',
                mb_strlen($line['name']) > 255 || mb_strlen($line['description']) > 5000                => 'the text is too long',
                ! is_numeric($line['quantity']) || $line['quantity'] < 0.01 || $line['quantity'] > 99999999 => 'enter how many',
                ! is_numeric($line['unit_price']) || abs((float) $line['unit_price']) >= self::TOO_MUCH => 'enter the price',
                abs((float) $line['quantity'] * (float) $line['unit_price']) >= self::TOO_MUCH            => 'the amount is too large',
                $line['unit_cost'] !== '' && (! is_numeric($line['unit_cost']) || $line['unit_cost'] < 0 || $line['unit_cost'] >= self::TOO_MUCH) => 'the cost must be a number',
                $line['tax_rate'] !== '' && (! is_numeric($line['tax_rate']) || $line['tax_rate'] < 0 || $line['tax_rate'] > 100) => 'the VAT must be between 0 and 100%',
                default => null,
            };

            if ($wrong !== null) {
                $errors[] = "Line {$n}: {$wrong}.";
            }

            $lines[] = [
                'name'            => $line['name'],
                'description'     => $line['description'] ?: null,
                'quantity'        => round((float) $line['quantity'], 2),
                'unit_price'      => round((float) $line['unit_price'], 2),
                'unit_cost'       => $line['unit_cost'] === '' ? null : round((float) $line['unit_cost'], 2),
                'tax_rate'        => $this->org()->effectiveTaxRate($line['tax_rate'] === '' ? null : (float) $line['tax_rate']),
                'item_id'         => in_array($line['item_id'], array_map(strval(...), $own), true) ? (int) $line['item_id'] : null,
                'subscription_id' => $this->ownSubscription((int) $line['subscription_id']),
            ];
        }

        if ($lines === []) {
            $errors[] = 'Add at least one line.';
        }
        if ($errors !== []) {
            $this->validator->setError('lines', implode(' ', $errors));
        }

        return $lines;
    }

    private function ownSubscription(int $id): ?int
    {
        return $id > 0 ? model(\App\Models\SubscriptionModel::class)->where('organisation_id', $this->org()->id)->find($id)?->id : null;
    }

    /**
     * A discount as negative lines: one for each VAT rate, in proportion.
     *
     * @param list<array<string, mixed>> $lines
     *
     * @return list<array<string, mixed>>
     */
    private function discountLines(array $lines, float $discount): array
    {
        $net = [];

        foreach ($lines as $line) {
            $rate       = (string) $line['tax_rate'];
            $net[$rate] = ($net[$rate] ?? 0.0) + round($line['quantity'] * $line['unit_price'], 2);
        }

        $discounts = [];
        foreach ($discount > 0 ? Money::split($discount, array_filter($net, static fn (float $part): bool => $part > 0)) : [] as $rate => $part) {
            if ($part > 0) {
                $discounts[] = ['name' => DocumentLine::DISCOUNT, 'quantity' => 1, 'unit_price' => -$part, 'tax_rate' => (float) $rate];
            }
        }

        return $discounts;
    }

    /**
     * The document's fields, with a new client added first if need be.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function withClient(array $data): array
    {
        if ($data['client_id'] === 'new') {
            $data['client_id'] = model(ClientModel::class)->insert([
                'organisation_id' => $this->org()->id,
                'name'            => $data['client_name'],
                'phone'           => $data['client_phone'] ?? null,
                'email'           => $data['client_email'] ?? null,
            ]);
        }

        return array_diff_key($data, array_flip(['client_name', 'client_phone', 'client_email']));
    }
}
