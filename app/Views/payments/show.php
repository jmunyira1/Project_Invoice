<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= $payment->isRefund() ? 'Refund' : 'Payment' ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('payments.index') ?>">Payments</a></li>
    <li class="breadcrumb-item active"><?= esc($payment->client->name) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php if ($payment->voided_at): ?>
    <div class="alert alert-secondary"><?= icon('x-circle', 'me-2') ?>Cancelled on <?= nice_date($payment->voided_at) ?>: <?= esc($payment->void_reason) ?></div>
<?php endif ?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div>
                        <div class="fs-3 fw-semibold <?= $payment->isRefund() ? 'text-danger' : 'text-success' ?>"><?= money($payment->amount) ?></div>
                        <div><?= $payment->isRefund() ? 'given back to' : 'from' ?> <a href="<?= route('clients.show', $payment->client) ?>"><?= esc($payment->client->name) ?></a></div>
                    </div>
                    <span class="badge badge-soft-<?= esc($payment->kind_badge) ?>"><?= esc($payment->kind_label) ?></span>
                </div>
                <dl class="row small mb-0">
                    <?php foreach ([
                        'Date'         => nice_date($payment->paid_on),
                        'Account'      => esc($payment->account->name ?? 'Not recorded'),
                        'How'          => esc($payment->method_label),
                        'Reference'    => $payment->reference === null ? null : esc($payment->reference),
                        'Tax kept back' => $payment->withheld > 0 ? money($payment->withheld) . ($payment->certificate ? ', certificate ' . esc($payment->certificate) : ', <span class="text-warning">no certificate yet</span>') : null,
                        'Project'      => $payment->project === null ? null : '<a href="' . route('projects.show', $payment->project) . '">' . esc($payment->project->title) . '</a>',
                        'Installment'  => $payment->installment === null ? null : esc($payment->installment->label),
                        'Gives back'   => $payment->refundedPayment === null ? null : '<a href="' . route('payments.show', $payment->refundedPayment) . '">' . money($payment->refundedPayment->amount) . ' paid on ' . nice_date($payment->refundedPayment->paid_on) . '</a>',
                        'Notes'        => $payment->notes === null ? null : nl2br(esc($payment->notes)),
                    ] as $label => $html): ?>
                        <?php if ($html !== null): ?><dt class="col-4 fw-normal text-muted"><?= $label ?></dt><dd class="col-8"><?= $html ?></dd><?php endif ?>
                    <?php endforeach ?>
                </dl>
            </div>
            <?php if (! $payment->voided_at): ?>
                <div class="card-footer d-flex flex-wrap gap-2">
                    <?php if (! $payment->isRefund()): ?>
                        <?= post_button(route('payments.receipt', $payment), $payment->receipt ? 'Receipt' : 'Make a receipt', 'btn btn-primary btn-sm', 'file-earmark-check') ?>
                    <?php endif ?>
                    <?= modal_link(route('payments.edit', $payment), 'Edit', 'btn btn-outline-secondary btn-sm', 'pencil') ?>
                    <?php if (! $payment->isRefund() && $payment->amount > $payment->refunded): ?>
                        <?= modal_link(route('payments.refund', $payment), 'Give back', 'btn btn-outline-secondary btn-sm', 'arrow-return-left') ?>
                    <?php endif ?>
                    <?= modal_link(route('payments.cancel', $payment), 'Cancel', 'btn btn-light btn-sm text-danger ms-auto', 'x-circle') ?>
                </div>
            <?php endif ?>
        </div>
    </div>
    <?php if (! $payment->isRefund()): ?>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h6 class="mb-0">What it paid</h6></div>
                <ul class="list-group list-group-flush">
                    <?php foreach ($payment->allocations as $allocation): ?>
                        <li class="list-group-item d-flex justify-content-between">
                            <a href="<?= route('documents.show', $allocation->document) ?>">Invoice <?= esc($allocation->document->number) ?></a>
                            <span><?= money($allocation->amount) ?></span>
                        </li>
                    <?php endforeach ?>
                    <?php foreach ($payment->refunds as $refund): ?>
                        <li class="list-group-item d-flex justify-content-between">
                            <a href="<?= route('payments.show', $refund) ?>">Given back on <?= nice_date($refund->paid_on) ?></a>
                            <span class="text-danger"><?= money($refund->amount) ?></span>
                        </li>
                    <?php endforeach ?>
                    <?php if ($payment->credit > 0): ?>
                        <li class="list-group-item d-flex justify-content-between">
                            <span>Left over, for the next invoice</span>
                            <span class="fw-semibold text-success"><?= money($payment->credit) ?></span>
                        </li>
                    <?php endif ?>
                </ul>
            </div>
        </div>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
