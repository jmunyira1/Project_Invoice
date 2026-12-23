<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Expenses<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Expenses</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <ul class="nav nav-pills small">
        <li class="nav-item"><a class="nav-link py-1 <?= $toPay ? '' : 'active' ?>" href="<?= route('expenses.index') ?>">Expenses</a></li>
        <li class="nav-item"><a class="nav-link py-1 <?= $toPay ? 'active' : '' ?>" href="<?= route('expenses.index', ['show' => 'to_pay']) ?>">To pay</a></li>
        <li class="nav-item"><a class="nav-link py-1" href="<?= route('repeat-expenses.index') ?>">Repeating</a></li>
        <li class="nav-item"><a class="nav-link py-1" href="<?= route('expense-categories.index') ?>">Categories</a></li>
    </ul>
    <?= modal_link(route('expenses.create'), 'Record an expense', 'btn btn-primary btn-sm', 'plus-lg') ?>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <?php if ($toPay || $search !== ''): ?>
            <h6 class="mb-0"><?= $toPay ? 'What you still have to pay' : 'Found on all dates' ?></h6>
        <?php else: ?>
            <?= view('partials/period_picker', ['period' => $period, 'keep' => array_filter(['category_id' => $categoryId])], ['saveData' => false]) ?>
        <?php endif ?>
        <form method="GET" class="d-flex flex-wrap gap-2">
            <?php foreach ($toPay ? ['show' => 'to_pay'] : $period->query() as $name => $value): ?>
                <input type="hidden" name="<?= esc($name) ?>" value="<?= esc($value) ?>">
            <?php endforeach ?>
            <select name="category_id" class="form-select form-select-sm w-auto" aria-label="Category" onchange="this.form.submit()">
                <option value="">All categories</option>
                <?php foreach ($categories as $group => $options): ?>
                    <optgroup label="<?= esc($group) ?>">
                        <?php foreach ($options as $id => $name): ?>
                            <option value="<?= esc($id) ?>"<?= $id === $categoryId ? ' selected' : '' ?>><?= esc($name) ?></option>
                        <?php endforeach ?>
                    </optgroup>
                <?php endforeach ?>
            </select>
            <input type="search" name="q" class="form-control form-control-sm w-auto" value="<?= esc($search) ?>" placeholder="Search" aria-label="Search">
        </form>
    </div>
    <div class="card-body p-0">
        <?= view('expenses/_list', [
            'expenses'  => $expenses,
            'emptyText' => $toPay ? 'You owe nobody anything.' : 'No expenses found.',
            'button'    => $toPay ? '' : modal_link(route('expenses.create'), 'Record an expense'),
        ], ['saveData' => false]) ?>
    </div>
    <?php if ($expenses !== []): ?>
        <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="fw-semibold"><?= $toPay ? 'Still to pay' : 'Total' ?>: <?= money($total) ?></span>
            <?= $pager->getPageCount() > 1 ? $pager->links('default', 'bootstrap') : '' ?>
        </div>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
