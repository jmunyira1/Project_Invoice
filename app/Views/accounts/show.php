<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($account->name) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('accounts.index') ?>">Accounts</a></li>
    <li class="breadcrumb-item active"><?= esc($account->name) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <div class="text-muted small">Balance now</div>
            <div class="fs-3 fw-semibold<?= $account->balance < 0 ? ' text-danger' : '' ?>"><?= money($account->balance) ?></div>
            <div class="text-muted small">Since <?= nice_date($account->opened_on) ?>, when it had <?= money($account->opening_balance) ?></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?= modal_link(route('accounts.check', $account), 'Check balance', 'btn btn-outline-primary btn-sm', 'check2-square') ?>
            <?= modal_link(route('accounts.edit', $account), 'Edit', 'btn btn-outline-secondary btn-sm', 'pencil') ?>
            <?= post_button(route('accounts.toggle', $account), $account->closed_at === null ? 'Stop using' : 'Use again', 'btn btn-light btn-sm') ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex align-items-center justify-content-between">
        <a href="<?= route('accounts.show', [$account, 'month' => $previous]) ?>" class="btn btn-light btn-sm" aria-label="Month before"><?= icon('chevron-left', '') ?></a>
        <h6 class="mb-0"><?= esc($month->format('F Y')) ?></h6>
        <a href="<?= route('accounts.show', [$account, 'month' => $next]) ?>" class="btn btn-light btn-sm" aria-label="Month after"><?= icon('chevron-right', '') ?></a>
    </div>
    <div class="card-body p-0">
        <?php if ($entries === []): ?>
            <?= view('partials/empty', ['icon' => 'journal', 'text' => 'Nothing went in or out this month.'], ['saveData' => false]) ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean align-middle mb-0">
                    <thead>
                    <tr>
                        <th class="d-none d-sm-table-cell">Date</th>
                        <th>What</th>
                        <th class="text-end d-none d-sm-table-cell">In</th>
                        <th class="text-end d-none d-sm-table-cell">Out</th>
                        <th class="text-end">Balance</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($entries as $entry): ?>
                        <tr>
                            <td class="text-muted small text-nowrap d-none d-sm-table-cell"><?= nice_date($entry->day) ?></td>
                            <td>
                                <?php $what = trim(implode(' · ', array_filter([$entry->party, $entry->details])), ' ·') ?>
                                <?php if ($entry->source === 'expense'): ?>
                                    <a href="<?= route('expenses.show', $entry->source_id) ?>"><?= esc($what ?: $entry->label) ?></a>
                                <?php elseif ($entry->source === 'payment'): ?>
                                    <a href="<?= route('payments.show', $entry->source_id) ?>"><?= esc($entry->party) ?></a>
                                <?php else: ?>
                                    <?= esc($what ?: $entry->label) ?>
                                <?php endif ?>
                                <div class="text-muted small"><?= esc(implode(' · ', array_filter([$what === '' ? null : $entry->label, $entry->reference]))) ?></div>
                                <div class="text-muted small d-sm-none"><?= nice_date($entry->day) ?></div>
                            </td>
                            <td class="text-end text-nowrap text-success d-none d-sm-table-cell"><?= $entry->amount > 0 ? number_format($entry->amount, 2) : '' ?></td>
                            <td class="text-end text-nowrap text-danger d-none d-sm-table-cell"><?= $entry->amount < 0 ? number_format(-$entry->amount, 2) : '' ?></td>
                            <td class="text-end text-nowrap">
                                <div class="d-sm-none <?= $entry->amount < 0 ? 'text-danger' : 'text-success' ?>"><?= ($entry->amount < 0 ? '−' : '+') . number_format(abs($entry->amount), 2) ?></div>
                                <?= number_format($entry->balance, 2) ?>
                            </td>
                            <td class="text-end">
                                <?php if ($entry->source === 'move' && $entry->kind !== 'fee'): ?>
                                    <?= modal_link(route('moves.cancel', $entry->source_id), '', 'btn btn-light btn-sm text-danger', 'x-circle', 'Cancel this entry') ?>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                    <tfoot>
                    <?php $first = $entries[array_key_last($entries)] ?>
                    <tr class="text-muted"><td class="d-none d-sm-table-cell"></td><td>Balance before that</td><td class="d-none d-sm-table-cell" colspan="2"></td><td class="text-end text-nowrap"><?= number_format($first->balance - $first->amount, 2) ?></td><td></td></tr>
                    </tfoot>
                </table>
            </div>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>
