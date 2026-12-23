<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Payments<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Payments</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <div class="text-muted small">Received from clients<?= $search === '' ? ', ' . esc($period->label()) : '' ?></div>
        <div class="fs-3 fw-semibold text-success"><?= money($total) ?></div>
    </div>
    <?= modal_link(route('payments.create'), 'Record a payment', 'btn btn-success btn-sm', 'plus-lg') ?>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <?php if ($search === ''): ?>
            <?= view('partials/period_picker', ['period' => $period], ['saveData' => false]) ?>
        <?php else: ?>
            <h6 class="mb-0">Found on all dates</h6>
        <?php endif ?>
        <form method="GET"><input type="search" name="q" class="form-control form-control-sm" value="<?= esc($search) ?>" placeholder="Client or M-Pesa code" aria-label="Search"></form>
    </div>
    <div class="card-body p-0">
        <?php if ($payments === []): ?>
            <?= view('partials/empty', ['icon' => 'cash-coin', 'text' => 'No payments found.', 'button' => modal_link(route('payments.create'), 'Record a payment', 'btn btn-success btn-sm')], ['saveData' => false]) ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th class="d-none d-sm-table-cell">Date</th>
                        <th>Client</th>
                        <th class="d-none d-md-table-cell">For</th>
                        <th class="d-none d-md-table-cell">How</th>
                        <th class="text-end">Amount</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr class="<?= $payment->voided_at ? 'opacity-50 text-decoration-line-through' : '' ?>">
                            <td class="text-muted small text-nowrap d-none d-sm-table-cell"><?= nice_date($payment->paid_on) ?></td>
                            <td>
                                <a href="<?= route('payments.show', $payment) ?>" class="fw-semibold"><?= esc($payment->client->name) ?></a>
                                <span class="badge badge-soft-<?= esc($payment->kind_badge) ?>"><?= esc($payment->kind_label) ?></span>
                                <div class="text-muted small d-md-none"><?= esc($payment->invoice_numbers ?? $payment->project->title ?? '') ?></div>
                                <div class="text-muted small d-sm-none"><?= nice_date($payment->paid_on) ?></div>
                            </td>
                            <td class="text-muted small d-none d-md-table-cell">
                                <?= str_replace(', ', ',<br>', esc($payment->invoice_numbers ?? '')) ?>
                                <?php if ($payment->project): ?><div><?= esc($payment->project->title) ?></div><?php endif ?>
                            </td>
                            <td class="text-muted small d-none d-md-table-cell">
                                <?= esc($payment->account->name ?? $payment->method_label) ?>
                                <?php if ($payment->reference): ?><div><?= esc($payment->reference) ?></div><?php endif ?>
                            </td>
                            <td class="text-end text-nowrap fw-semibold <?= $payment->isRefund() ? 'text-danger' : '' ?>"><?= number_format($payment->isRefund() ? -$payment->amount : $payment->amount, 2) ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pager->getPageCount() > 1): ?>
                <div class="p-3 border-top"><?= $pager->links('default', 'bootstrap') ?></div>
            <?php endif ?>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>
