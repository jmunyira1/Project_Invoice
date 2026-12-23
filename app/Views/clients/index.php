<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Clients<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Clients</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $new = modal_link(route('clients.create'), 'Add client', 'btn btn-primary btn-sm', 'plus-lg') ?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <form method="GET"><input type="search" name="q" class="form-control form-control-sm" value="<?= esc($search) ?>" placeholder="Name, phone or email" aria-label="Search"></form>
        <?= $new ?>
    </div>
    <div class="card-body p-0">
        <?php if ($clients === []): ?>
            <?= view('partials/empty', ['icon' => 'people', 'text' => $search === '' ? 'No clients yet.' : 'Nothing found.', 'button' => $new], ['saveData' => false]) ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Client</th>
                        <th class="d-none d-md-table-cell">Phone</th>
                        <th class="d-none d-lg-table-cell">Email</th>
                        <th class="text-center d-none d-sm-table-cell">Projects</th>
                        <th class="text-end">Owes you</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($clients as $client): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="avatar-circle d-none d-sm-inline-flex" style="width:34px;height:34px;font-size:12px"><?= esc($client->initials) ?></span>
                                    <a href="<?= route('clients.show', $client) ?>" class="fw-semibold"><?= esc($client->name) ?></a>
                                </div>
                            </td>
                            <td class="text-nowrap d-none d-md-table-cell"><?= $client->phone ? '<a class="text-muted" href="tel:' . esc($client->phone) . '">' . esc($client->phone) . '</a>' : '—' ?></td>
                            <td class="d-none d-lg-table-cell"><?= $client->email ? '<a class="text-muted" href="mailto:' . esc($client->email) . '">' . esc($client->email) . '</a>' : '—' ?></td>
                            <td class="text-center text-muted d-none d-sm-table-cell"><?= esc($client->projects_count) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if (isset($owed[$client->id])): ?><span class="fw-semibold"><?= number_format($owed[$client->id], 2) ?></span><?php endif ?>
                                <?php if (($credit[$client->id] ?? 0) > 0): ?><div class="text-success small"><?= number_format($credit[$client->id], 2) ?> in advance</div><?php endif ?>
                            </td>
                            <td class="text-end"><?= modal_link(route('clients.edit', $client), '', 'btn btn-light btn-sm', 'pencil', 'Edit') ?></td>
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
