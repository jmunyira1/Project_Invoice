<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($supplier->name) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('suppliers.index') ?>">Suppliers</a></li>
    <li class="breadcrumb-item active"><?= esc($supplier->name) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row g-4">
    <div class="col-xl-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="avatar-circle" style="width:48px;height:48px"><?= esc($supplier->initials) ?></span>
                    <div>
                        <h5 class="mb-0"><?= esc($supplier->name) ?></h5>
                        <span class="text-muted small"><?= esc($supplier->type_label) ?></span>
                    </div>
                </div>
                <?php foreach (['telephone' => $supplier->phone, 'envelope' => $supplier->email, 'credit-card-2-front' => $supplier->kra_pin ? "KRA PIN {$supplier->kra_pin}" : null] as $symbol => $value): ?>
                    <?php if ($value): ?><div class="small mb-1"><?= icon($symbol, 'me-2 text-muted') ?><?= esc($value) ?></div><?php endif ?>
                <?php endforeach ?>
                <?php if ($supplier->pay_to): ?>
                    <div class="mt-3 small"><span class="text-muted">How to pay</span><div style="white-space:pre-line"><?= esc($supplier->pay_to) ?></div></div>
                <?php endif ?>
                <?php if ($supplier->notes): ?>
                    <div class="mt-3 small text-muted" style="white-space:pre-line"><?= esc($supplier->notes) ?></div>
                <?php endif ?>
                <hr>
                <div class="d-flex justify-content-between"><span class="text-muted">Bought in all</span><span><?= money($spent) ?></span></div>
                <div class="d-flex justify-content-between fw-semibold"><span>You owe</span><span class="<?= $owed > 0 ? 'text-danger' : '' ?>"><?= money($owed) ?></span></div>
            </div>
            <div class="card-footer d-flex gap-2">
                <?= modal_link(route('suppliers.edit', $supplier), 'Edit', 'btn btn-outline-secondary btn-sm', 'pencil') ?>
                <?php if ($expenses === []): ?>
                    <?= post_button(route('suppliers.destroy', $supplier), 'Delete', 'btn btn-light btn-sm text-danger', 'trash', 'DELETE', "Delete {$supplier->name}?") ?>
                <?php endif ?>
            </div>
        </div>
    </div>
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0">Expenses</h6>
                <?= modal_link(route('expenses.create', ['supplier_id' => $supplier->id]), 'Record', icon: 'plus-lg') ?>
            </div>
            <div class="card-body p-0">
                <?= view('expenses/_list', ['expenses' => $expenses, 'without' => 'supplier'], ['saveData' => false]) ?>
                <?php if ($pager->getPageCount() > 1): ?>
                    <div class="p-3 border-top"><?= $pager->links('default', 'bootstrap') ?></div>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
