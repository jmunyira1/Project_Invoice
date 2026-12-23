<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($expense->title) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('expenses.index') ?>">Expenses</a></li>
    <li class="breadcrumb-item active"><?= esc($expense->title) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php if ($expense->voided_at): ?>
    <div class="alert alert-secondary"><?= icon('x-circle', 'me-2') ?>Cancelled on <?= nice_date($expense->voided_at) ?>: <?= esc($expense->void_reason) ?></div>
<?php endif ?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div>
                        <div class="fs-3 fw-semibold"><?= money($expense->amount) ?></div>
                        <?php if ($expense->foreign_amount): ?><div class="text-muted small"><?= esc($expense->foreign_currency) ?> <?= number_format($expense->foreign_amount, 2) ?></div><?php endif ?>
                    </div>
                    <span class="badge badge-soft-<?= esc($expense->status_badge) ?>"><?= esc($expense->status_label) ?></span>
                </div>
                <dl class="row small mb-0">
                    <?php foreach ([
                        'Paid to'        => $expense->supplier === null ? null : '<a href="' . route('suppliers.show', $expense->supplier) . '">' . esc($expense->supplier->name) . '</a>',
                        'Category'       => esc($expense->category->name ?? 'None'),
                        'Date'           => nice_date($expense->incurred_on),
                        'Pay by'         => $expense->due_on === null ? null : nice_date($expense->due_on),
                        'Project'        => $expense->project === null ? null : '<a href="' . route('projects.show', $expense->project) . '">' . esc($expense->project->title) . '</a>',
                        'For'            => $expense->document === null ? null : '<a href="' . route('documents.show', $expense->document) . '">' . esc($expense->document->number) . '</a>',
                        'VAT in it'      => $expense->tax_amount ? money($expense->tax_amount) : null,
                        'Their number'   => $expense->reference === null ? null : esc($expense->reference),
                        'eTIMS number'   => $expense->etims_number === null ? '<span class="text-muted">None</span>' : esc($expense->etims_number),
                        'Notes'          => $expense->notes === null ? null : nl2br(esc($expense->notes)),
                    ] as $label => $html): ?>
                        <?php if ($html !== null): ?><dt class="col-4 fw-normal text-muted"><?= $label ?></dt><dd class="col-8"><?= $html ?></dd><?php endif ?>
                    <?php endforeach ?>
                </dl>
                <?php if ($expense->receipt_path): ?>
                    <a href="<?= route('expenses.receipt', $expense) ?>" class="btn btn-light btn-sm mt-2"><?= icon('paperclip') ?><?= esc($expense->receipt_name) ?></a>
                <?php endif ?>
            </div>
            <?php if (! $expense->voided_at): ?>
                <div class="card-footer d-flex flex-wrap gap-2">
                    <?php if ($expense->balance > 0): ?><?= modal_link(route('expenses.pay', $expense), 'Pay', 'btn btn-success btn-sm', 'cash-coin') ?><?php endif ?>
                    <?= modal_link(route('expenses.edit', $expense), 'Edit', 'btn btn-outline-secondary btn-sm', 'pencil') ?>
                    <?= modal_link(route('expenses.cancel', $expense), 'Cancel expense', 'btn btn-light btn-sm text-danger ms-auto', 'x-circle') ?>
                </div>
            <?php endif ?>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h6 class="mb-0">Paid</h6></div>
            <div class="card-body p-0">
                <?php if ($expense->payments === []): ?>
                    <p class="text-muted text-center py-4 mb-0 small">Not paid yet.</p>
                <?php endif ?>
                <?php foreach ($expense->payments as $payment): ?>
                    <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom<?= $payment->voided_at ? ' opacity-50' : '' ?>">
                        <div>
                            <div class="<?= $payment->voided_at ? 'text-decoration-line-through' : 'fw-semibold' ?>"><?= money($payment->amount) ?></div>
                            <div class="text-muted small">
                                <?= esc(implode(' · ', array_filter([
                                    nice_date($payment->paid_on),
                                    $payment->account->name ?? 'own money',
                                    $payment->reference,
                                    $payment->fee > 0 ? 'charges ' . number_format($payment->fee, 2) : null,
                                    $payment->withheld > 0 ? 'tax kept back ' . number_format($payment->withheld, 2) : null,
                                    $payment->voided_at ? "cancelled: {$payment->void_reason}" : null,
                                ]))) ?>
                            </div>
                        </div>
                        <?php if (! $payment->voided_at): ?>
                            <?= modal_link(route('expense-payments.cancel', $payment), '', 'btn btn-light btn-sm text-danger', 'x-circle', 'Cancel this payment') ?>
                        <?php endif ?>
                    </div>
                <?php endforeach ?>
                <?php if ($expense->balance > 0 && $expense->paid > 0): ?>
                    <div class="d-flex justify-content-between px-3 py-2 fw-semibold"><span>Still to pay</span><span class="text-danger"><?= money($expense->balance) ?></span></div>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
