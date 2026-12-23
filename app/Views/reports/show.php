<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('reports.index') ?>">Reports</a></li>
    <li class="breadcrumb-item active"><?= esc($title) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <?php if ($period !== null): ?>
            <?= view('partials/period_picker', ['period' => $period, 'keep' => array_filter(['by' => $by])], ['saveData' => false]) ?>
        <?php endif ?>
        <?php if ($by !== null): ?>
            <div class="btn-group btn-group-sm" role="group" aria-label="How to count">
                <?php foreach (\App\Libraries\Figures::BY as $value => $text): ?>
                    <a href="<?= route('reports.show', [$name, 'by' => $value] + $query) ?>" class="btn btn-outline-primary <?= $value === $by ? 'active' : '' ?>" title="<?= esc($text) ?>"><?= $value === 'money' ? 'By payments' : 'By invoices' ?></a>
                <?php endforeach ?>
            </div>
        <?php endif ?>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-light btn-sm" onclick="window.print()"><?= icon('printer') ?>Print</button>
        <a href="<?= route('reports.excel', [$name] + $query) ?>" class="btn btn-light btn-sm"><?= icon('download') ?>Excel</a>
    </div>
</div>

<p class="text-muted">
    <?= $period === null ? 'Today, ' . nice_date(\CodeIgniter\I18n\Time::today()) : esc($period->label()) ?>, in <?= esc(current_org()->currency) ?>.
    <?php if ($by !== null): ?>Counted by: <?= esc(lcfirst(\App\Libraries\Figures::BY[$by])) ?>.<?php endif ?>
</p>

<?php foreach ($notices as $notice): ?>
    <div class="alert alert-info py-2 small"><?= icon('info-circle', 'me-2') ?><?= $notice ?></div>
<?php endforeach ?>

<?php if ($months !== null): ?>
    <div class="card mb-4"><div class="card-body"><?= view('partials/chart_months', ['months' => $months], ['saveData' => false]) ?></div></div>
<?php endif ?>

<?php foreach ($tables as $table): ?>
    <div class="card mb-4">
        <?php if (count($tables) > 1): ?><div class="card-header"><?= esc($table->title) ?></div><?php endif ?>
        <div class="card-body p-0">
            <?= view('reports/_table', ['table' => $table], ['saveData' => false]) ?>
        </div>
        <?php if ($table->note !== null): ?><div class="card-footer text-muted small"><?= esc($table->note) ?></div><?php endif ?>
    </div>
<?php endforeach ?>
<?= $this->endSection() ?>
