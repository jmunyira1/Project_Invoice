<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($client->name) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('clients.index') ?>">Clients</a></li>
    <li class="breadcrumb-item active"><?= esc($client->name) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $whatsapp = \App\Libraries\DocumentMessage::internationalNumber($client->phone) ?>
<div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
    <?= modal_link(route('payments.create', ['client_id' => $client->id]), 'Record payment', 'btn btn-success btn-sm', 'cash-coin') ?>
    <?= view('documents/_new_menu', ['query' => ['client_id' => $client->id]], ['saveData' => false]) ?>
    <a href="<?= route('clients.statement', $client) ?>" class="btn btn-outline-secondary btn-sm"><?= icon('list-columns') ?>Statement</a>
</div>
<div class="row g-4">
    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="avatar-circle" style="width:52px;height:52px;font-size:1.1rem"><?= esc($client->initials) ?></span>
                    <div class="flex-grow-1">
                        <h5 class="mb-0"><?= esc($client->name) ?></h5>
                        <?php if ($client->kra_pin): ?><div class="text-muted small">PIN <?= esc($client->kra_pin) ?></div><?php endif ?>
                    </div>
                    <?= modal_link(route('clients.edit', $client), '', 'btn btn-light btn-sm', 'pencil', 'Edit') ?>
                </div>
                <div class="small d-grid gap-2">
                    <div><?= icon('telephone', 'text-muted me-2') ?><?= $client->phone ? '<a href="tel:' . esc($client->phone) . '">' . esc($client->phone) . '</a>' : '<span class="text-muted">No phone</span>' ?>
                        <?php if ($whatsapp): ?><a href="https://wa.me/<?= esc($whatsapp) ?>" target="_blank" rel="noopener" class="ms-2 text-success"><?= icon('whatsapp') ?>WhatsApp</a><?php endif ?></div>
                    <div><?= icon('envelope', 'text-muted me-2') ?><?= $client->email ? '<a href="mailto:' . esc($client->email) . '">' . esc($client->email) . '</a>' : '<span class="text-muted">No email</span>' ?></div>
                    <?php if ($client->address): ?><div class="d-flex"><?= icon('geo-alt', 'text-muted me-2') ?><span style="white-space:pre-line"><?= esc($client->address) ?></span></div><?php endif ?>
                </div>
            </div>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Owes you</span>
                    <span class="fw-semibold"><?= money($owed) ?></span>
                </div>
                <?php if ($overdue > 0): ?>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Of which overdue</span><span class="fw-semibold text-danger"><?= money($overdue) ?></span></div>
                <?php endif ?>
                <?php if ($credit > 0): ?>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Paid in advance</span><span class="fw-semibold text-success"><?= money($credit) ?></span></div>
                <?php endif ?>
                <hr class="my-2">
                <div class="d-flex justify-content-between"><span class="text-muted">Value of all projects</span><span><?= money($client->total_project_value) ?></span></div>
            </div>
        </div>
        <div class="card mb-4">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0">Repeat services</h6>
                <?= modal_link(route('subscriptions.create', ['client_id' => $client->id]), '', 'btn btn-outline-secondary btn-sm', 'plus-lg', 'Add a repeat service') ?>
            </div>
            <?php if ($subscriptions === []): ?>
                <p class="text-muted small text-center py-3 mb-0">None.</p>
            <?php else: ?>
                <?= view('subscriptions/_table', ['subscriptions' => $subscriptions, 'without' => 'client'], ['saveData' => false]) ?>
            <?php endif ?>
        </div>
        <?php if ($projects === [] && $documents === [] && $payments === [] && $subscriptions === []): ?>
            <?= post_button(route('clients.destroy', $client), 'Delete this client', 'btn btn-link btn-sm text-danger p-0', 'trash', 'DELETE', 'Delete this client?') ?>
        <?php endif ?>
    </div>

    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0">Projects</h6>
                <?= modal_link(route('projects.create', ['client_id' => $client->id]), 'New project', 'btn btn-outline-secondary btn-sm', 'plus-lg') ?>
            </div>
            <?php if ($projects === []): ?>
                <p class="text-muted text-center py-4 mb-0">No projects yet for this client.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-clean table-hover align-middle mb-0">
                        <thead><tr><th>Project</th><th>Status</th><th class="d-none d-sm-table-cell">Due date</th><th class="text-end">Value</th></tr></thead>
                        <tbody>
                        <?php foreach ($projects as $project): ?>
                            <tr>
                                <td><a href="<?= route('projects.show', $project) ?>" class="fw-semibold"><?= esc($project->title) ?></a></td>
                                <td><span class="badge badge-soft-<?= esc($project->status_badge) ?> text-capitalize"><?= esc($project->status) ?></span></td>
                                <td class="text-muted small text-nowrap d-none d-sm-table-cell"><?= nice_date($project->due_date) ?></td>
                                <td class="text-end text-nowrap"><?= number_format($project->total_value, 2) ?></td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            <?php endif ?>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0">Latest documents</h6>
                <a href="<?= route('documents.index', ['q' => $client->name]) ?>" class="small fw-normal">All</a>
            </div>
            <?php if ($documents === []): ?>
                <p class="text-muted text-center py-4 mb-0">No documents yet.</p>
            <?php else: ?>
                <?= view('documents/_table', ['documents' => $documents, 'without' => 'client'], ['saveData' => false]) ?>
            <?php endif ?>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0">Latest payments</h6>
                <a href="<?= route('payments.index', ['q' => $client->name]) ?>" class="small fw-normal">All</a>
            </div>
            <?php if ($payments === []): ?>
                <p class="text-muted text-center py-4 mb-0">No payments yet.</p>
            <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($payments as $payment): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <a href="<?= route('payments.show', $payment) ?>" class="fw-semibold <?= $payment->isRefund() ? 'text-danger' : '' ?>"><?= $payment->isRefund() ? '−' : '' ?><?= money($payment->amount) ?></a>
                                <span class="badge badge-soft-<?= esc($payment->kind_badge) ?>"><?= esc($payment->kind_label) ?></span>
                                <div class="text-muted small"><?= esc(implode(' · ', array_filter([$payment->account->name ?? $payment->method_label, $payment->reference, $payment->invoice_numbers]))) ?></div>
                            </div>
                            <span class="text-muted small text-nowrap"><?= nice_date($payment->paid_on) ?></span>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
