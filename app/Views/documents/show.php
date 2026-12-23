<?= $this->extend('layouts/app') ?>

<?php
$pdf      = route('documents.pdf', $document);
$isDraft  = $document->is_draft;
$counts   = $document->voided_at === null;
$isBill   = $document->type === 'invoice';
$written  = in_array($document->type, ['invoice', 'quote', 'delivery_note'], true);
$unpaid   = $isBill && $counts && ! $isDraft && $document->balance > 0;
$isOwner  = auth()->user()->isOwner();
?>
<?= $this->section('title') ?><?= esc($document->type_label) ?> <?= esc($document->number) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('documents.index') ?>">Documents</a></li>
    <li class="breadcrumb-item active"><?= esc($document->number) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge badge-soft-<?= esc($document->status_badge) ?>"><?= esc($document->status_label) ?></span>
        <a href="<?= route('clients.show', $document->client) ?>" class="text-decoration-none"><?= icon('person') ?><?= esc($document->client->name) ?></a>
        <?php if ($document->project): ?><a href="<?= route('projects.show', $document->project) ?>" class="text-decoration-none text-muted"><?= icon('kanban') ?><?= esc($document->project->title) ?></a><?php endif ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($unpaid): ?>
            <?= modal_link(route('payments.create', ['document_id' => $document->id]), 'Record payment', 'btn btn-success btn-sm', 'cash-coin') ?>
        <?php endif ?>
        <?php if ($document->type === 'quote' && $counts && $document->accepted !== 0): ?>
            <?= post_button(route('documents.copy', $document), 'Make the invoice', 'btn btn-success btn-sm', 'file-earmark-plus', fields: ['type' => 'invoice'],
                confirm: $document->accepted === 1 ? '' : 'Did the client accept this quote? It is marked as accepted, and you get an invoice to check.') ?>
        <?php endif ?>
        <?php if ($counts): ?>
            <?= view('documents/_send_menu', ['document' => $document, 'reminder' => false], ['saveData' => false]) ?>
        <?php endif ?>
        <?php if ($isDraft && $written): ?>
            <a href="<?= route('documents.edit', $document) ?>" class="btn btn-outline-secondary btn-sm"><?= icon('pencil') ?>Edit</a>
        <?php endif ?>
        <a href="<?= $pdf ?>" target="_blank" class="btn btn-outline-secondary btn-sm"><?= icon('eye') ?><?= $isDraft ? 'Preview' : 'PDF' ?></a>
        <div class="dropdown">
            <button type="button" class="btn btn-light btn-sm" data-bs-toggle="dropdown" aria-label="More"><?= icon('three-dots-vertical', '') ?></button>
            <div class="dropdown-menu dropdown-menu-end">
                <?php if ($unpaid && $isDraft === false): ?>
                    <?= modal_link(route('documents.email', [$document, 'reminder' => 1]), 'Send a reminder by email', 'dropdown-item', 'bell') ?>
                <?php endif ?>
                <?php if ($isBill && $counts): ?>
                    <?= post_button(route('documents.copy', $document), 'Make a delivery note', 'dropdown-item', 'truck', fields: ['type' => 'delivery_note']) ?>
                    <?= modal_link(route('expenses.create', ['document_id' => $document->id]), 'Add what you bought for it', 'dropdown-item', 'receipt') ?>
                    <?= modal_link(route('documents.etims', $document), 'eTIMS number', 'dropdown-item', 'patch-check') ?>
                <?php endif ?>
                <?php if ($document->type === 'quote' && $counts && ! $isDraft): ?>
                    <?php if ($document->accepted !== 1): ?><?= post_button(route('documents.answer', $document), 'They said yes', 'dropdown-item', 'hand-thumbs-up', fields: ['accepted' => 1]) ?><?php endif ?>
                    <?php if ($document->accepted !== 0): ?><?= post_button(route('documents.answer', $document), 'They said no', 'dropdown-item', 'hand-thumbs-down', fields: ['accepted' => 0]) ?><?php endif ?>
                    <?php if ($document->accepted !== null): ?><?= post_button(route('documents.answer', $document), 'No answer yet', 'dropdown-item', 'arrow-counterclockwise', fields: ['accepted' => '']) ?><?php endif ?>
                <?php endif ?>
                <?php if ($written): ?>
                    <?= post_button(route('documents.copy', $document), 'Make a copy', 'dropdown-item', 'copy') ?>
                <?php endif ?>
                <?php if ($counts && ! $isDraft && $document->share_token): ?>
                    <?= post_button(route('documents.newLink', $document), 'Stop the old link', 'dropdown-item', 'link-45deg', confirm: 'The link you sent before stops working. Go on?') ?>
                <?php endif ?>
                <?php if ($counts): ?><div class="dropdown-divider"></div><?php endif ?>
                <?php if ($isDraft): ?>
                    <?= post_button(route('documents.destroy', $document), 'Delete this draft', 'dropdown-item text-danger', 'trash', 'DELETE', 'Delete this draft?') ?>
                <?php elseif ($counts): ?>
                    <?php if ($document->total_paid <= 0 && $document->etims_number === null && $document->accepted === null && $written): ?>
                        <?= post_button(route('documents.backToDraft', $document), 'Back to draft', 'dropdown-item', 'arrow-counterclockwise', confirm: 'Only do this if your client does not have it yet. Go on?') ?>
                    <?php endif ?>
                    <?= modal_link(route('documents.cancel', $document), 'Cancel this ' . strtolower($document->type_label), 'dropdown-item text-danger', 'x-circle') ?>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>

<?php if ($document->voided_at): ?>
    <div class="alert alert-secondary d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span><?= icon('x-circle', 'me-2') ?>Cancelled on <?= nice_date($document->voided_at) ?>: <?= esc($document->void_reason) ?></span>
        <?php if ($written && $copies === []): ?><?= post_button(route('documents.copy', $document), 'Make a corrected copy', 'btn btn-secondary btn-sm', 'copy') ?><?php endif ?>
    </div>
<?php elseif ($isDraft): ?>
    <div class="alert alert-info"><?= icon('info-circle', 'me-2') ?>This is a draft: only you see it, and it does not count yet. Once you send it, it can no longer be changed.</div>
<?php elseif ($credit > 0): ?>
    <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span><?= icon('piggy-bank', 'me-2') ?><?= esc($document->client->name) ?> has <?= money($credit) ?> paid in advance.</span>
        <?= post_button(route('documents.useCredit', $document), 'Use it for this invoice', 'btn btn-success btn-sm') ?>
    </div>
<?php endif ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card mb-4">
            <?php if ($document->type === 'receipt'): ?>
                <div class="card-body">
                    <div class="fs-3 fw-semibold text-success"><?= money($document->amount) ?></div>
                    <?php if ($document->payment): ?>
                        <div class="text-muted">
                            Received on <?= nice_date($document->payment->paid_on) ?> by <?= esc($document->payment->method_label) ?><?= $document->payment->reference ? ', ' . esc($document->payment->reference) : '' ?>.
                            <a href="<?= route('payments.show', $document->payment) ?>">See the payment</a>
                        </div>
                    <?php endif ?>
                </div>
            <?php else: ?>
                <?= view('documents/_lines', ['document' => $document], ['saveData' => false]) ?>
            <?php endif ?>
            <?php if ($document->notes): ?><div class="card-footer small text-muted"><?= nl2br(esc($document->notes)) ?></div><?php endif ?>
        </div>

        <?php /* Phones cannot show a PDF inside a page. */ ?>
        <div class="card p-0 overflow-hidden d-none d-lg-block">
            <iframe src="<?= $pdf ?>" loading="lazy" style="width:100%;height:70vh;border:0;display:block" title="<?= esc($document->type_label) ?> <?= esc($document->number) ?>"></iframe>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-body">
                <dl class="row small mb-0">
                    <?php foreach ([
                        'Date'       => nice_date($document->issue_date),
                        ($document->type === 'quote' ? 'Valid until' : 'Due') => $document->due_date === null ? null : '<span class="' . ($document->is_overdue ? 'text-danger fw-semibold' : '') . '">' . nice_date($document->due_date) . '</span>',
                        'Sent'       => $document->sent_at === null || $document->type === 'receipt' ? null : nice_date($document->sent_at),
                        'Reminded'   => $document->reminded_at === null ? null : nice_date($document->reminded_at),
                        'Answered'   => $document->answered_at === null ? null : nice_date($document->answered_at),
                        'eTIMS number' => $document->etims_number === null ? null : ($document->etims_link ? '<a href="' . esc($document->etims_link) . '" target="_blank" rel="noopener">' . esc($document->etims_number) . '</a>' : esc($document->etims_number)),
                        'Made from'  => $document->source === null ? null : '<a href="' . route('documents.show', $document->source) . '">' . esc($document->source->type_label) . ' ' . esc($document->source->number) . '</a>',
                        'Design'     => esc($document->template->name),
                    ] as $label => $html): ?>
                        <?php if ($html !== null): ?><dt class="col-4 fw-normal text-muted"><?= $label ?></dt><dd class="col-8"><?= $html ?></dd><?php endif ?>
                    <?php endforeach ?>
                </dl>
                <?php foreach ($copies as $copy): ?>
                    <div class="small"><?= icon('arrow-return-right') ?><a href="<?= route('documents.show', $copy) ?>"><?= esc($copy->type_label) ?> <?= esc($copy->number) ?></a> <span class="text-muted"><?= esc(strtolower($copy->status_label)) ?></span></div>
                <?php endforeach ?>
            </div>
        </div>

        <?php if ($document->allocations !== []): ?>
            <div class="card mb-4">
                <div class="card-header"><h6 class="mb-0">Payments</h6></div>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($document->allocations as $allocation): ?>
                        <li class="list-group-item d-flex justify-content-between">
                            <a href="<?= route('payments.show', $allocation->payment) ?>"><?= nice_date($allocation->payment->paid_on) ?>, <?= esc($allocation->payment->method_label) ?></a>
                            <span class="text-nowrap"><?= money($allocation->amount) ?></span>
                        </li>
                    <?php endforeach ?>
                </ul>
            </div>
        <?php endif ?>

        <?php if ($isBill && $counts && ($document->expected_cost !== null || $document->expenses !== [])): ?>
            <div class="card mb-4">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div><h6 class="mb-0">What it costs you</h6><small class="text-muted fw-normal">Your client does not see this</small></div>
                    <?= modal_link(route('expenses.create', ['document_id' => $document->id]), '', 'btn btn-outline-secondary btn-sm', 'plus-lg', 'Add an expense') ?>
                </div>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($document->expenses as $expense): ?>
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <a href="<?= route('expenses.show', $expense) ?>"><?= esc($expense->title) ?></a>
                            <span class="text-nowrap"><?= money($expense->net_cost) ?></span>
                        </li>
                    <?php endforeach ?>
                    <?php if ($document->expected_cost !== null): ?>
                        <li class="list-group-item d-flex justify-content-between text-muted"><span>Expected cost</span><span class="text-nowrap"><?= money($document->expected_cost) ?></span></li>
                    <?php endif ?>
                    <?php $cost = $document->actual_cost > 0 ? $document->actual_cost : $document->expected_cost ?>
                    <li class="list-group-item d-flex justify-content-between fw-semibold">
                        <span><?= $document->actual_cost > 0 ? 'Left for you' : 'Expected to be left' ?></span>
                        <span class="text-nowrap <?= $document->subtotal < $cost ? 'text-danger' : 'text-success' ?>"><?= money($document->subtotal - $cost) ?></span>
                    </li>
                </ul>
            </div>
        <?php endif ?>

        <?php if ($counts && ! $isDraft && $document->share_token): ?>
            <div class="card mb-4">
                <div class="card-body small">
                    <label class="form-label" for="share-link">Link for your client</label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="share-link" class="form-control" readonly value="<?= route('share.show', $document->share_token) ?>" onfocus="this.select()">
                        <button type="button" class="btn btn-outline-secondary" data-copy="#share-link">Copy</button>
                    </div>
                    <div class="form-text">Anyone with this link can see this document, without logging in.</div>
                </div>
            </div>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>
