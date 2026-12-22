<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Clients<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Clients</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between pb-0">
                <h5>All Clients</h5>
                <a href="<?= route('clients.create') ?>"
                   hx-get="<?= route('clients.create') ?>" hx-target="#app-modal-content"
                   class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg me-1"></i>Add Client
                </a>
            </div>

            <div class="card-body p-0">
                <?php if ($clients === []): ?>
                    <div class="text-center py-5 text-muted">
                        <i data-feather="users" style="width:40px;height:40px;opacity:.3"
                           class="mb-3 d-block mx-auto"></i>
                        <p class="mb-2">No clients yet.</p>
                        <a href="<?= route('clients.create') ?>"
                           hx-get="<?= route('clients.create') ?>" hx-target="#app-modal-content"
                           class="btn btn-primary btn-sm">
                            Add your first client
                        </a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Client</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th class="text-center">Projects</th>
                                <th class="text-end">Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($clients as $client): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php /* Avatar circle */ ?>
                                            <div
                                                class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center flex-shrink-0"
                                                style="width:34px;height:34px;font-size:12px;font-weight:600;">
                                                <?= esc($client->initials) ?>
                                            </div>
                                            <div>
                                                <a href="<?= route('clients.show', $client) ?>"
                                                   class="fw-semibold text-dark d-block">
                                                    <?= esc($client->name) ?>
                                                </a>
                                                <?php if ($client->address): ?>
                                                    <small
                                                        class="text-muted"><?= esc(mb_strimwidth((string) $client->address, 0, 40, '…')) ?></small>
                                                <?php endif ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($client->email): ?>
                                            <a href="mailto:<?= esc($client->email) ?>" class="text-muted">
                                                <?= esc($client->email) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif ?>
                                    </td>
                                    <td><?= esc($client->phone ?? '—') ?></td>
                                    <td class="text-center">
                                        <span class="badge badge-light-primary">
                                            <?= esc($client->projects_count) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <a href="<?= route('clients.show', $client) ?>"
                                           class="btn btn-light btn-sm me-1"
                                           title="View">
                                            <i data-feather="eye" style="width:13px;height:13px"></i>
                                        </a>
                                        <a href="<?= route('clients.edit', $client) ?>"
                                           hx-get="<?= route('clients.edit', $client) ?>" hx-target="#app-modal-content"
                                           class="btn btn-light btn-sm me-1"
                                           title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form method="POST"
                                              action="<?= route('clients.destroy', $client) ?>"
                                              class="d-inline"
                                              onsubmit="return confirm('Delete <?= esc(addslashes($client->name)) ?>? This cannot be undone.')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="_method" value="DELETE">
                                            <button type="submit"
                                                    class="btn btn-light btn-sm text-danger"
                                                    title="Delete">
                                                <i data-feather="trash-2" style="width:13px;height:13px"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($pager->getPageCount() > 1): ?>
                        <div class="p-3 border-top">
                            <?= $pager->links('default', 'bootstrap') ?>
                        </div>
                    <?php endif ?>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
