<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Reports<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Reports</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row g-3">
    <?php foreach ($reports as $name => [$title, $text, $icon]): ?>
        <div class="col-md-6 col-xl-4">
            <a href="<?= route('reports.show', $name) ?>" class="card h-100 mb-0 text-body text-decoration-none">
                <div class="card-body d-flex align-items-start gap-3">
                    <span class="stat-icon badge-soft-primary"><?= icon($icon, '') ?></span>
                    <div>
                        <div class="fw-semibold"><?= esc($title) ?></div>
                        <div class="text-muted small"><?= esc($text) ?></div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach ?>
</div>

<div class="card mt-4">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h6 class="mb-1"><?= icon('file-earmark-spreadsheet', 'me-2') ?>All your records in one Excel file</h6>
            <p class="text-muted small mb-0">Documents, payments, expenses, accounts, clients and suppliers: for an accountant, or to keep a copy.</p>
        </div>
        <form method="GET" action="<?= route('reports.export') ?>" class="d-flex gap-2">
            <select name="period" class="form-select form-select-sm" aria-label="Period">
                <?php foreach (['' => 'Everything', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_year' => 'This year', 'last_year' => 'Last year'] as $value => $label): ?>
                    <option value="<?= $value ?>"><?= $label ?></option>
                <?php endforeach ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm text-nowrap"><?= icon('download') ?>Excel</button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
