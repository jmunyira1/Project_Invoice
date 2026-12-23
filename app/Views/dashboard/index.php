<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Dashboard<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Dashboard</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $tile = static fn (string $label, string $value, string $note, string $url): string => view('partials/tile', compact('label', 'value', 'note', 'url'), ['saveData' => false]) ?>
<div class="row g-3 mb-4">
    <?php if ($owner): ?>
        <?= $tile(
            'Money you have',
            money(array_sum(array_map(static fn ($a) => $a->balance, $accounts))),
            implode('<br>', array_map(static fn ($a) => esc($a->name) . ' ' . number_format($a->balance, 2), array_slice($accounts, 0, 4))),
            route('accounts.index'),
        ) ?>
        <?= $tile(
            'Profit this month',
            money($profit),
            money($income) . ' came in<br>' . esc($before) . ': ' . money($profitBefore),
            route('reports.show', 'profit'),
        ) ?>
    <?php endif ?>
    <?= $tile(
        'Clients owe you',
        money($owedToYou),
        $overdue > 0 ? '<span class="text-danger">' . icon('exclamation-circle') . money($overdue) . ' overdue</span>' : 'Nothing is overdue',
        route('documents.index', ['status' => 'unpaid']),
    ) ?>
    <?= $tile(
        'You owe',
        money($youOwe),
        $late > 0 ? '<span class="text-danger">' . icon('exclamation-circle') . money($late) . ' late</span>' : 'Nothing is late',
        route('expenses.index', ['show' => 'to_pay']),
    ) ?>
</div>

<div class="row g-4">
    <div class="col-xl-<?= $owner ? 6 : 12 ?>">
        <div class="card h-100 mb-0">
            <div class="card-header"><?= icon('list-check', 'me-2') ?>What needs doing</div>
            <div class="card-body p-0">
                <?php if ($todo === []): ?>
                    <?= view('partials/empty', ['icon' => 'check2-circle', 'text' => 'Nothing is waiting for you.'], ['saveData' => false]) ?>
                <?php else: ?>
                    <div class="list-group list-group-flush py-2"><?= view('partials/todo', ['items' => $todo], ['saveData' => false]) ?></div>
                <?php endif ?>
            </div>
        </div>
    </div>

    <?php if ($owner): ?>
        <div class="col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <span>Income and expenses</span>
                    <a href="<?= route('reports.show', ['profit', 'period' => 'this_year']) ?>" class="small fw-normal">Report</a>
                </div>
                <div class="card-body"><?= view('partials/chart_months', ['months' => $months], ['saveData' => false]) ?></div>
            </div>
        </div>
    <?php endif ?>

    <div class="col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Unpaid invoices</span>
                <?php if ($invoicesCount > count($invoices)): ?><a href="<?= route('documents.index', ['status' => 'unpaid']) ?>" class="small fw-normal">All <?= esc($invoicesCount) ?></a><?php endif ?>
            </div>
            <div class="card-body p-0">
                <?php if ($invoices === []): ?>
                    <?= view('partials/empty', ['icon' => 'file-earmark-check', 'text' => 'No client owes you anything.', 'button' => '<a href="' . route('documents.create', ['type' => 'invoice']) . '" class="btn btn-primary btn-sm">New invoice</a>'], ['saveData' => false]) ?>
                <?php else: ?>
                    <table class="table table-clean align-middle mb-0">
                        <tbody>
                        <?php foreach ($invoices as $invoice): ?>
                            <tr>
                                <td>
                                    <a href="<?= route('documents.show', $invoice) ?>" class="fw-semibold"><?= esc($invoice->client->name) ?></a>
                                    <div class="text-muted small"><?= esc($invoice->number) ?><?php if ($invoice->due_date): ?> · <span class="<?= is_past($invoice->due_date) ? 'text-danger' : '' ?>"><?= is_past($invoice->due_date) ? 'was due' : 'due' ?> <?= nice_date($invoice->due_date) ?></span><?php endif ?></div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <span class="d-block d-sm-inline mb-1 me-sm-2"><?= number_format($invoice->owed, 2) ?></span>
                                    <?= modal_link(route('payments.create', ['document_id' => $invoice->id]), 'Record payment', 'btn btn-outline-success btn-sm', '', "The client paid {$invoice->number}") ?>
                                </td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                <?php endif ?>
            </div>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span>Latest payments</span>
                <a href="<?= route('payments.index') ?>" class="small fw-normal">All</a>
            </div>
            <div class="card-body p-0">
                <?php if ($payments === []): ?>
                    <?= view('partials/empty', ['icon' => 'cash-coin', 'text' => 'No payments yet.'], ['saveData' => false]) ?>
                <?php else: ?>
                    <table class="table table-clean align-middle mb-0">
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td>
                                    <a href="<?= route('payments.show', $payment) ?>" class="fw-semibold"><?= esc($payment->client->name) ?></a>
                                    <div class="text-muted small"><?= nice_date($payment->paid_on) ?><?= $payment->invoice_numbers ? ' · ' . esc($payment->invoice_numbers) : '' ?></div>
                                </td>
                                <td class="text-end text-nowrap <?= $payment->isRefund() ? 'text-danger' : 'text-success' ?>"><?= number_format($payment->isRefund() ? -$payment->amount : $payment->amount, 2) ?></td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                <?php endif ?>
            </div>
        </div>
    </div>

    <?php if ($projects !== []): ?>
        <div class="col-12">
            <div class="card mb-0">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <span>Active projects</span>
                    <a href="<?= route('projects.index') ?>" class="small fw-normal">All projects</a>
                </div>
                <div class="card-body p-0">
                    <table class="table table-clean align-middle mb-0">
                        <tbody>
                        <?php foreach ($projects as $project): ?>
                            <tr>
                                <td>
                                    <a href="<?= route('projects.show', $project) ?>" class="fw-semibold"><?= esc($project->title) ?></a>
                                    <div class="text-muted small"><?= esc($project->client->name) ?></div>
                                </td>
                                <td class="text-end small <?= is_past($project->due_date) ? 'text-danger' : 'text-muted' ?>"><?= $project->due_date ? (is_past($project->due_date) ? 'Was due ' : 'Due ') . nice_date($project->due_date) : '' ?></td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
