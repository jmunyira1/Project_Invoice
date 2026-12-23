<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Repeating Expenses<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('expenses.index') ?>">Expenses</a></li>
    <li class="breadcrumb-item active">Repeating</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $going = array_filter($repeats, static fn ($r) => $r->stopped_at === null) ?>
<div class="card">
    <div class="card-header"><h6 class="mb-0">These are added to “To pay” by themselves, a week before they are due</h6></div>
    <div class="card-body p-0">
        <?php if ($repeats === []): ?>
            <?= view('partials/empty', ['icon' => 'arrow-repeat', 'text' => 'Nothing repeats yet. Record an expense such as rent or internet, and choose under “More details” how often it comes back.', 'button' => modal_link(route('expenses.create'), 'Record an expense')], ['saveData' => false]) ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean align-middle mb-0">
                    <thead><tr><th>What</th><th class="d-none d-sm-table-cell">How often</th><th class="d-none d-sm-table-cell">Next</th><th class="text-end">Amount</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($repeats as $repeat): ?>
                        <tr class="<?= $repeat->stopped_at ? 'opacity-50' : '' ?>">
                            <td>
                                <?= esc($repeat->title) ?>
                                <div class="text-muted small"><?= esc($repeat->supplier->name ?? $repeat->category->name ?? '') ?></div>
                                <div class="text-muted small d-sm-none"><?= esc($repeat->period_label) ?><?= $repeat->stopped_at ? ' · Stopped' : ', next ' . nice_date($repeat->next_on) ?></div>
                            </td>
                            <td class="text-muted small d-none d-sm-table-cell"><?= esc($repeat->period_label) ?></td>
                            <td class="text-muted small text-nowrap d-none d-sm-table-cell"><?= $repeat->stopped_at ? 'Stopped' : nice_date($repeat->next_on) ?></td>
                            <td class="text-end text-nowrap"><?= number_format($repeat->amount, 2) ?><?php if ($repeat->foreign_amount): ?><div class="text-muted small"><?= esc($repeat->foreign_currency) ?> <?= number_format($repeat->foreign_amount, 2) ?></div><?php endif ?></td>
                            <td class="text-end text-nowrap">
                                <?= modal_link(route('repeat-expenses.edit', $repeat), '', 'btn btn-light btn-sm', 'pencil', 'Edit') ?>
                                <?= post_button(route('repeat-expenses.toggle', $repeat), $repeat->stopped_at ? 'Start again' : 'Stop') ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </div>
    <?php if ($going !== []): ?>
        <div class="card-footer">Together about <strong><?= money(array_sum(array_map(static fn ($r) => $r->monthly_amount, $going))) ?></strong> a month</div>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
