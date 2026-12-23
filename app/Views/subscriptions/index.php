<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Repeat Services<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Repeat services</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $new = modal_link(route('subscriptions.create'), 'Add', 'btn btn-primary btn-sm', 'plus-lg') ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <div class="text-muted small">Comes in every month, on average</div>
        <div class="fs-3 fw-semibold text-success"><?= money($monthly) ?></div>
        <?php if ($costs > 0): ?><div class="small text-muted"><?= money($monthly - $costs) ?> after what it costs you</div><?php endif ?>
    </div>
    <?= $new ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?php if ($subscriptions === []): ?>
            <?= view('partials/empty', ['icon' => 'arrow-repeat', 'text' => 'Hosting, maintenance, support … Add what clients pay for every month or year, and its invoices are prepared for you.', 'button' => $new], ['saveData' => false]) ?>
        <?php else: ?>
            <?= view('subscriptions/_table', ['subscriptions' => $subscriptions], ['saveData' => false]) ?>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>
