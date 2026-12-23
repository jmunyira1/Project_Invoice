<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Suppliers &amp; Freelancers<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Suppliers</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="card">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0">Who you pay</h6>
        <?= modal_link(route('suppliers.create'), 'Add', icon: 'plus-lg') ?>
    </div>
    <div class="card-body p-0">
        <?php if ($suppliers === []): ?>
            <?= view('partials/empty', [
                'icon' => 'person-badge',
                'text' => 'Nobody yet. They are also added by themselves when you type a new name on an expense.',
                'button' => modal_link(route('suppliers.create'), 'Add a supplier or freelancer'),
            ], ['saveData' => false]) ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th class="d-none d-md-table-cell">Phone</th>
                        <th class="text-end d-none d-sm-table-cell">Bought in all</th>
                        <th class="text-end">You owe</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td>
                                <a href="<?= route('suppliers.show', $supplier) ?>" class="fw-semibold"><?= esc($supplier->name) ?></a>
                                <div class="text-muted small"><?= esc($supplier->type_label) ?></div>
                            </td>
                            <td class="text-muted small d-none d-md-table-cell"><?= esc($supplier->phone ?? '—') ?></td>
                            <td class="text-end text-muted d-none d-sm-table-cell"><?= number_format((float) $supplier->spent, 2) ?></td>
                            <td class="text-end fw-semibold <?= $supplier->owed > 0 ? 'text-danger' : 'text-muted' ?>"><?= number_format((float) $supplier->owed, 2) ?></td>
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
