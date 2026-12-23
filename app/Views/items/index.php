<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Products &amp; Services<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Products &amp; services</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $new = modal_link(route('items.create'), 'Add', 'btn btn-primary btn-sm', 'plus-lg') ?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <form method="GET"><input type="search" name="q" class="form-control form-control-sm" value="<?= esc($search) ?>" placeholder="Search" aria-label="Search"></form>
        <?= $new ?>
    </div>
    <div class="card-body p-0">
        <?php if ($items === []): ?>
            <?= view('partials/empty', ['icon' => 'box-seam', 'text' => $search === '' ? 'Add what you sell with its price. Then you only pick it when you write an invoice.' : 'Nothing found.', 'button' => $new], ['saveData' => false]) ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean table-hover align-middle mb-0">
                    <thead>
                    <tr><th>Name</th><th class="text-end">Price</th><th class="text-end d-none d-sm-table-cell">Costs you</th><th class="text-end d-none d-sm-table-cell">You earn</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <?= modal_link(route('items.edit', $item), $item->name, 'fw-semibold') ?>
                                <div class="text-muted small"><?= esc($item->type_label) ?><?= $item->description ? ' · ' . esc($item->description) : '' ?></div>
                            </td>
                            <td class="text-end text-nowrap"><?= number_format($item->unit_price, 2) ?></td>
                            <td class="text-end text-nowrap text-muted d-none d-sm-table-cell"><?= $item->unit_cost === null ? '—' : number_format($item->unit_cost, 2) ?></td>
                            <td class="text-end text-nowrap d-none d-sm-table-cell <?= $item->margin < 0 ? 'text-danger' : '' ?>">
                                <?= $item->margin === null ? '—' : number_format($item->margin, 2) ?>
                                <?php if ($item->margin !== null && $item->unit_price > 0): ?><span class="text-muted small">(<?= round($item->margin / $item->unit_price * 100) ?>%)</span><?php endif ?>
                            </td>
                            <td class="text-end"><?= post_button(route('items.destroy', $item), '', 'btn btn-light btn-sm text-danger', 'trash', 'DELETE', "Delete {$item->name}? Documents that have it stay as they are.", title: 'Delete') ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pager->getPageCount() > 1): ?><div class="p-3 border-top"><?= $pager->links('default', 'bootstrap') ?></div><?php endif ?>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>
