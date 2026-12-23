<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Expense Categories<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('expenses.index') ?>">Expenses</a></li>
    <li class="breadcrumb-item active">Categories</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="card">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0">How your expenses are grouped in the profit report</h6>
        <?= modal_link(route('expense-categories.create'), 'Add', icon: 'plus-lg') ?>
    </div>
    <div class="card-body p-0">
        <table class="table table-clean align-middle mb-0">
            <?php foreach ([1 => 'For the work you sell', 0 => 'Running the business'] as $direct => $heading): ?>
                <thead><tr><th><?= $heading ?></th><th class="text-end">Expenses</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($categories as $category): ?>
                    <?php if ((int) $category->is_direct === $direct): ?>
                        <tr>
                            <td><?= esc($category->name) ?></td>
                            <td class="text-end text-muted"><?= esc($category->used) ?></td>
                            <td class="text-end">
                                <?= modal_link(route('expense-categories.edit', $category), '', 'btn btn-light btn-sm', 'pencil', 'Edit') ?>
                                <?php if ($category->code === null && ! $category->used): ?>
                                    <?= post_button(route('expense-categories.destroy', $category), '', 'btn btn-light btn-sm text-danger', 'trash', 'DELETE', "Delete {$category->name}?", title: 'Delete') ?>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endif ?>
                <?php endforeach ?>
                </tbody>
            <?php endforeach ?>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
