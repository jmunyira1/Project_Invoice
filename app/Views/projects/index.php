<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Projects<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Projects</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php /* How many there are of each status; click to see only those */ ?>
<div class="row g-3 mb-4">
    <?php foreach (\App\Entities\Project::STATUSES as $name): ?>
        <div class="col-4 col-md">
            <a href="<?= route('projects.index', $name === $status ? [] : ['status' => $name]) ?>" class="card h-100 mb-0 text-center text-decoration-none <?= $name === $status ? 'border-primary' : '' ?>">
                <div class="card-body p-2">
                    <div class="fs-4 fw-semibold text-<?= esc(\App\Entities\Project::badgeFor($name)) ?>"><?= esc($statusCounts[$name] ?? 0) ?></div>
                    <small class="text-muted text-capitalize"><?= esc($name) ?></small>
                </div>
            </a>
        </div>
    <?php endforeach ?>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= esc($status) ?>"><?php endif ?>
            <input type="search" name="q" class="form-control form-control-sm w-auto" value="<?= esc($search) ?>" placeholder="Project or client" aria-label="Search">
            <?php if ($status !== '' || $search !== ''): ?><a href="<?= route('projects.index') ?>" class="small fw-normal">Show all</a><?php endif ?>
        </form>
        <?= modal_link(route('projects.create'), 'New project', 'btn btn-primary btn-sm', 'plus-lg') ?>
    </div>
    <div class="card-body p-0">
        <?php if ($projects === []): ?>
            <?= view('partials/empty', [
                'icon'   => 'kanban',
                'text'   => $status !== '' || $search !== '' ? 'No projects found.' : 'No projects yet.',
                'button' => modal_link(route('projects.create'), 'New project'),
            ], ['saveData' => false]) ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Project</th>
                        <th class="d-none d-sm-table-cell">Client</th>
                        <th>Status</th>
                        <th class="d-none d-md-table-cell">Due</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($projects as $project): ?>
                        <tr>
                            <td>
                                <a href="<?= route('projects.show', $project) ?>" class="fw-semibold"><?= esc($project->title) ?></a>
                                <div class="text-muted small"><?= esc($project->deliverables_count) ?> deliverable<?= $project->deliverables_count !== 1 ? 's' : '' ?></div>
                                <div class="small d-sm-none"><?= esc($project->client->name) ?></div>
                            </td>
                            <td class="d-none d-sm-table-cell"><a href="<?= route('clients.show', $project->client) ?>" class="text-body text-decoration-none"><?= esc($project->client->name) ?></a></td>
                            <td><span class="badge badge-soft-<?= esc($project->status_badge) ?> text-capitalize"><?= esc($project->status) ?></span></td>
                            <td class="small text-nowrap d-none d-md-table-cell <?= $project->status === 'active' && is_past($project->due_date) ? 'text-danger' : 'text-muted' ?>"><?= nice_date($project->due_date) ?></td>
                            <td class="text-end text-nowrap">
                                <?= modal_link(route('projects.edit', $project), '', 'btn btn-light btn-sm', 'pencil', 'Edit') ?>
                                <?= post_button(route('projects.destroy', $project), '', 'btn btn-light btn-sm text-danger', 'trash', 'DELETE', 'Delete this project and everything in it?', title: 'Delete') ?>
                            </td>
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