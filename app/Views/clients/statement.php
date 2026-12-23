<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Statement<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('clients.index') ?>">Clients</a></li>
    <li class="breadcrumb-item"><a href="<?= route('clients.show', $client) ?>"><?= esc($client->name) ?></a></li>
    <li class="breadcrumb-item active">Statement</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $pdf = route('clients.statement.pdf', [$client, ...$period->query()]); $name = 'Statement-' . $period->from . '-' . $period->to . '.pdf' ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <?= view('partials/period_picker', ['period' => $period], ['saveData' => false]) ?>
    <div class="d-flex gap-2" data-pdf-ahead="<?= esc($pdf) ?>">
        <button type="button" class="btn btn-primary btn-sm" data-pdf="<?= esc($pdf) ?>" data-pdf-name="<?= esc($name) ?>" data-pdf-title="Statement from <?= esc(org_name()) ?>" data-pdf-share hidden><?= icon('share') ?>Share the PDF</button>
        <a href="<?= esc($pdf) ?>" target="_blank" class="btn btn-outline-secondary btn-sm"><?= icon('eye') ?>PDF</a>
        <a href="<?= esc($pdf) ?>&download=1" class="btn btn-outline-secondary btn-sm"><?= icon('download') ?>Download</a>
    </div>
</div>
<div class="card">
    <div class="card-header">
        <h6 class="mb-0"><?= esc($client->name) ?></h6>
        <small class="text-muted fw-normal"><?= esc($statement->period) ?></small>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle mb-0">
            <thead><tr><th class="d-none d-sm-table-cell">Date</th><th>Details</th><th class="text-end d-none d-sm-table-cell">Invoiced</th><th class="text-end d-none d-sm-table-cell">Paid</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
            <tr class="text-muted"><td class="d-none d-sm-table-cell"></td><td>Balance brought forward</td><td class="d-none d-sm-table-cell" colspan="2"></td><td class="text-end"><?= number_format($statement->opening, 2) ?></td></tr>
            <?php foreach ($statement->rows as $row): ?>
                <tr>
                    <td class="text-muted small text-nowrap d-none d-sm-table-cell"><?= nice_date($row->day) ?></td>
                    <td><a class="text-body" href="<?= $row->document ? route('documents.show', $row->document) : route('payments.show', $row->payment) ?>"><?= esc($row->text) ?></a><div class="text-muted small d-sm-none"><?= nice_date($row->day) ?></div></td>
                    <td class="text-end text-nowrap d-none d-sm-table-cell"><?= $row->charged == 0 ? '' : number_format($row->charged, 2) ?></td>
                    <td class="text-end text-nowrap text-success d-none d-sm-table-cell"><?= $row->paid == 0 ? '' : number_format($row->paid, 2) ?></td>
                    <td class="text-end text-nowrap">
                        <div class="d-sm-none <?= $row->charged > $row->paid ? '' : 'text-success' ?>"><?= ($row->charged > $row->paid ? '+' : '−') . number_format(abs($row->charged - $row->paid), 2) ?></div>
                        <?= number_format($row->balance, 2) ?>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
            <tfoot>
            <tr><th class="d-none d-sm-table-cell" colspan="3"></th><th class="text-end"><?= $statement->closing < 0 ? 'Paid in advance' : 'Still to pay' ?></th><th class="text-end text-nowrap"><?= money(abs($statement->closing)) ?></th></tr>
            </tfoot>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
