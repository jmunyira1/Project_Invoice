<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Accounts<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Accounts</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php if (! $started): ?>
    <div class="card border-primary mb-4">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h5 class="mb-1"><?= icon('flag', 'me-2 text-primary') ?>Start here: how much do you have now?</h5>
                <p class="mb-0 text-muted">Enter what is in M-Pesa, the bank and cash today. From then on the app keeps the balances for you.</p>
            </div>
            <?= modal_link(route('accounts.start'), 'Enter balances', 'btn btn-primary') ?>
        </div>
    </div>
<?php endif ?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <div class="text-muted small">Money you have now</div>
        <div class="fs-3 fw-semibold"><?= money(array_sum(array_map(static fn ($a) => $a->balance, $open))) ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?= modal_link(route('moves.create', ['direction' => 'both']), 'Move', 'btn btn-outline-primary btn-sm', 'arrow-left-right') ?>
        <?= modal_link(route('moves.create', ['direction' => 'in']), 'Money in', 'btn btn-outline-success btn-sm', 'box-arrow-in-down') ?>
        <?= modal_link(route('moves.create', ['direction' => 'out']), 'Money out', 'btn btn-outline-danger btn-sm', 'box-arrow-up') ?>
        <?= modal_link(route('accounts.create'), 'Add account', 'btn btn-primary btn-sm', 'plus-lg') ?>
    </div>
</div>

<div class="row g-3">
    <?php foreach ($open as $account): ?>
        <div class="col-md-6 col-xl-4">
            <div class="card h-100 mb-0">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="stat-icon badge-soft-primary"><?= icon($account->icon, '') ?></span>
                        <div class="flex-grow-1 overflow-hidden">
                            <a href="<?= route('accounts.show', $account) ?>" class="fw-semibold text-body text-decoration-none d-block text-truncate"><?= esc($account->name) ?></a>
                            <span class="text-muted small"><?= esc($account->type_label) ?></span>
                        </div>
                    </div>
                    <div class="fs-4 fw-semibold<?= $account->balance < 0 ? ' text-danger' : '' ?>"><?= money($account->balance) ?></div>
                    <div class="text-muted small">
                        <?= $account->checked_on === null ? 'Not checked against the real balance yet' : 'Checked on ' . nice_date($account->checked_on) ?>
                    </div>
                    <?php if ($account->balance < 0): ?>
                        <div class="text-danger small">Below zero: something that came in is probably not recorded yet.</div>
                    <?php endif ?>
                </div>
                <div class="card-footer bg-transparent d-flex gap-2">
                    <a href="<?= route('accounts.show', $account) ?>" class="btn btn-light btn-sm"><?= icon('list-ul') ?>History</a>
                    <?= modal_link(route('accounts.check', $account), 'Check balance', 'btn btn-light btn-sm', 'check2-square') ?>
                    <?= modal_link(route('accounts.edit', $account), '', 'btn btn-light btn-sm ms-auto', 'pencil', 'Edit') ?>
                </div>
            </div>
        </div>
    <?php endforeach ?>
</div>

<?php if ($closed !== []): ?>
    <h6 class="mt-4 text-muted">No longer used</h6>
    <ul class="list-group">
        <?php foreach ($closed as $account): ?>
            <li class="list-group-item d-flex align-items-center justify-content-between">
                <a href="<?= route('accounts.show', $account) ?>" class="text-body"><?= esc($account->name) ?></a>
                <?= post_button(route('accounts.toggle', $account), 'Use again') ?>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
<?= $this->endSection() ?>
