<?php use CodeIgniter\I18n\Time; ?>
<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Dashboard<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Dashboard</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php /* ── KPI Cards ─────────────────────────────────────────── */ ?>
<div class="row g-3 mb-4">

    <div class="col-sm-6 col-xl-3">
        <div class="card mb-0">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="text-muted f-13">Total Revenue</span>
                    <div class="bg-light-primary rounded p-2">
                        <i data-feather="trending-up" style="width:16px;height:16px" class="text-primary"></i>
                    </div>
                </div>
                <h4 class="mb-1"><?= esc($currency) ?> <?= number_format($totalRevenue, 2) ?></h4>
                <small class="text-muted">All time collected</small>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card mb-0">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="text-muted f-13">Outstanding</span>
                    <div class="bg-light-warning rounded p-2">
                        <i data-feather="clock" style="width:16px;height:16px" class="text-warning"></i>
                    </div>
                </div>
                <h4 class="mb-1"><?= esc($currency) ?> <?= number_format($outstanding, 2) ?></h4>
                <small class="text-muted">Unpaid sent invoices</small>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card mb-0">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="text-muted f-13">Active Projects</span>
                    <div class="bg-light-success rounded p-2">
                        <i data-feather="briefcase" style="width:16px;height:16px" class="text-success"></i>
                    </div>
                </div>
                <h4 class="mb-1"><?= esc($activeProjects) ?></h4>
                <small class="text-muted">Active &amp; quoted</small>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card mb-0">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="text-muted f-13">This Month</span>
                    <div class="bg-light-info rounded p-2">
                        <i data-feather="calendar" style="width:16px;height:16px" class="text-info"></i>
                    </div>
                </div>
                <h4 class="mb-1"><?= esc($currency) ?> <?= number_format($monthRevenue, 2) ?></h4>
                <small class="text-muted"><?= esc(date('F Y')) ?></small>
            </div>
        </div>
    </div>

</div>

<?php /* ── Row 2: Projects + Payments ───────────────────────── */ ?>
<div class="row g-4 mb-4">

    <?php /* Recent Projects */ ?>
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between pb-0">
                <h6 class="mb-0">Recent Projects</h6>
                <a href="<?= route('projects.index') ?>" class="f-13 text-primary">View all</a>
            </div>
            <div class="card-body p-0">
                <?php if ($recentProjects !== []): foreach ($recentProjects as $project): ?>
                    <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <div
                                class="rounded-circle bg-light d-flex align-items-center justify-content-center flex-shrink-0"
                                style="width:32px;height:32px">
                                <i data-feather="briefcase" style="width:14px;height:14px" class="text-muted"></i>
                            </div>
                            <div>
                                <a href="<?= route('projects.show', $project) ?>"
                                   class="fw-semibold text-dark f-14 d-block">
                                    <?= esc($project->title) ?>
                                </a>
                                <small class="text-muted"><?= esc($project->client->name) ?></small>
                            </div>
                        </div>
                        <div class="text-end">
                        <span class="badge badge-light-<?= $project->status_badge ?> text-capitalize d-block mb-1">
                            <?= esc($project->status) ?>
                        </span>
                            <?php if ($project->due_date): ?>
                                <small class="text-muted"><?= esc($project->due_date->format('d M')) ?></small>
                            <?php endif ?>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <div class="text-center py-4 text-muted">
                        <p class="mb-1 f-14">No projects yet.</p>
                        <a href="<?= route('projects.create') ?>" class="btn btn-primary btn-sm">
                            Create one
                        </a>
                    </div>
                <?php endif ?>
            </div>
        </div>
    </div>

    <?php /* Recent Payments */ ?>
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between pb-0">
                <h6 class="mb-0">Recent Payments</h6>
                <a href="<?= route('payments.index') ?>" class="f-13 text-primary">View all</a>
            </div>
            <div class="card-body p-0">
                <?php if ($recentPayments !== []): foreach ($recentPayments as $pay): ?>
                    <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                        <div>
                        <span class="fw-semibold f-14 d-block">
                            <?= esc($currency) ?> <?= number_format($pay->amount, 2) ?>
                        </span>
                            <small class="text-muted">
                                <?= esc($pay->client_name) ?> · <?= esc(ucfirst($pay->method)) ?>
                            </small>
                        </div>
                        <div class="text-end">
                            <small class="text-muted d-block">
                                <?= esc(Time::parse($pay->paid_on)->format('d M Y')) ?>
                            </small>
                            <?php if ($pay->reference): ?>
                                <small class="text-muted"><?= esc($pay->reference) ?></small>
                            <?php endif ?>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <div class="text-center py-4 text-muted">
                        <p class="mb-0 f-14">No payments recorded yet.</p>
                    </div>
                <?php endif ?>
            </div>
        </div>
    </div>

</div>

<?php /* ── Row 3: Project status + Unpaid invoices ──────────── */ ?>
<div class="row g-4">

    <?php /* Project breakdown */ ?>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header pb-0">
                <h6 class="mb-0">Project Breakdown</h6>
            </div>
            <div class="card-body">
                <?php $total = array_sum($projectStatusCounts) ?>
            <?php foreach (['draft' => 'secondary', 'quoted' => 'info', 'active' => 'primary', 'completed' => 'success', 'cancelled' => 'danger'] as $status => $color): ?>
                    <?php
                    $count = $projectStatusCounts[$status] ?? 0;
                    $pct   = $total > 0 ? round($count / $total * 100) : 0;
                    ?>
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge badge-light-<?= esc($color) ?>"
                                  style="width:10px;height:10px;border-radius:50%;padding:0">&nbsp;</span>
                            <span class="text-capitalize f-14"><?= esc($status) ?></span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <div class="progress flex-grow-1" style="width:80px;height:6px">
                                <div class="progress-bar bg-<?= esc($color) ?>" style="width:<?= esc($pct) ?>%"></div>
                            </div>
                            <span class="fw-semibold f-13"
                                  style="min-width:20px;text-align:right"><?= esc($count) ?></span>
                        </div>
                    </div>
                <?php endforeach ?>
            </div>
        </div>
    </div>

    <?php /* Unpaid invoices */ ?>
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between pb-0">
                <h6 class="mb-0">Unpaid Invoices</h6>
                <a href="<?= route('documents.index') ?>" class="f-13 text-primary">View all</a>
            </div>
            <div class="card-body p-0">
                <?php if ($unpaidInvoices !== []): foreach ($unpaidInvoices as $inv): ?>
                    <?php $isOverdue = $inv->due_date && Time::parse($inv->due_date)->isPast(); ?>
                    <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                        <div>
                            <a href="<?= route('documents.show', $inv->id) ?>"
                               class="fw-semibold text-dark f-14 d-block">
                                <?= esc($inv->number) ?>
                            </a>
                            <small class="text-muted"><?= esc($inv->client_name) ?> · <?= esc($inv->project_title) ?></small>
                        </div>
                        <div class="text-end">
                        <span class="fw-semibold f-14 <?= $isOverdue ? 'text-danger' : 'text-warning' ?> d-block">
                            <?= esc($currency) ?> <?= number_format($inv->balance, 2) ?>
                        </span>
                            <?php if ($inv->due_date): ?>
                                <small class="<?= $isOverdue ? 'text-danger' : 'text-muted' ?>">
                                    <?= $isOverdue ? 'Overdue · ' : 'Due ' ?><?= esc(Time::parse($inv->due_date)->format('d M Y')) ?>
                                </small>
                            <?php endif ?>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <div class="text-center py-4">
                        <i data-feather="check-circle" style="width:28px;height:28px"
                           class="text-success mb-2 d-block mx-auto"></i>
                        <p class="text-muted mb-0 f-14">All invoices are settled.</p>
                    </div>
                <?php endif ?>
            </div>
        </div>
    </div>

</div>
<?= $this->endSection() ?>
