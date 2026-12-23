<?php /* Installment plan */ ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0"><i class="bi bi-calendar2-week me-2"></i>Installment Plan</h6>
        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#addInstallment">
            <i class="bi bi-plus-lg"></i>
        </button>
    </div>

    <div class="collapse border-bottom bg-body-tertiary" id="addInstallment">
        <form class="p-3" method="POST" action="<?= route('projects.installments.store', $project) ?>"
              hx-post="<?= route('projects.installments.store', $project) ?>"
              hx-target="#project-body" hx-swap="outerHTML">
            <?= csrf_field() ?>
            <div class="mb-2">
                <label class="form-label small">Label *</label>
                <input type="text" name="label" class="form-control form-control-sm" placeholder="e.g. Deposit, Milestone 1" required>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <label class="form-label small">Amount *</label>
                    <input type="number" name="amount" class="form-control form-control-sm" min="0.01" step="0.01" required>
                </div>
                <div class="col-6">
                    <label class="form-label small">Due date</label>
                    <input type="date" name="due_date" class="form-control form-control-sm">
                </div>
            </div>
            <button type="submit" class="btn btn-success btn-sm w-100 mt-2">Add installment</button>
        </form>
    </div>

    <div class="card-body p-0">
        <?php if ($project->installments !== []): foreach ($project->installments as $inst): ?>
            <div class="px-3 py-2 border-bottom <?= $inst->effective_status === 'overdue' ? 'bg-danger-subtle' : '' ?>">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="fw-semibold small"><?= esc($inst->label) ?></span>
                        <span class="badge badge-soft-<?= esc($inst->status_badge) ?> ms-1"><?= esc($inst->status_label) ?></span>
                        <div class="text-muted" style="font-size:.72rem">
                            <?php if ($inst->due_date): ?>
                                <i class="bi bi-calendar-event me-1"></i>Due <?= esc($inst->due_date->format('d M Y')) ?>
                            <?php else: ?>
                                No due date
                            <?php endif ?>
                        </div>
                    </div>
                    <div class="text-end">
                        <div class="fw-semibold small"><?= esc($currency) ?> <?= number_format($inst->amount, 2) ?></div>
                        <div class="text-muted" style="font-size:.72rem">
                            Paid <?= number_format($inst->paid, 2) ?>
                        </div>
                    </div>
                </div>
                <div class="progress mt-2" style="height:5px">
                    <div class="progress-bar <?= esc($inst->effective_status === 'paid' ? 'bg-success' : ($inst->effective_status === 'overdue' ? 'bg-danger' : 'bg-info')) ?>"
                         style="width: <?= esc($inst->progress * 100) ?>%"></div>
                </div>
                <div class="d-flex justify-content-end gap-1 mt-2">
                    <?php if ($inst->document): ?>
                        <a href="<?= route('documents.show', $inst->document) ?>" class="btn btn-light btn-sm py-0"><?= esc($inst->document->number) ?></a>
                    <?php elseif ($inst->balance > 0): ?>
                        <a href="<?= route('documents.create', ['type' => 'invoice', 'project_id' => $project->id, 'part' => 'installment', 'installment_id' => $inst->id]) ?>"
                           class="btn btn-outline-primary btn-sm py-0"><i class="bi bi-file-earmark-plus me-1"></i>Invoice</a>
                    <?php endif ?>
                    <?php if ($inst->balance > 0): ?>
                        <?= modal_link(route('payments.create', ['installment_id' => $inst->id]), 'Record payment', 'btn btn-outline-success btn-sm py-0', 'cash') ?>
                    <?php endif ?>
                    <button class="btn btn-light btn-sm py-0" data-bs-toggle="collapse" data-bs-target="#editI<?= esc($inst->id) ?>" title="Edit">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <form method="POST" action="<?= route('projects.installments.destroy', [$project, $inst]) ?>"
                          hx-delete="<?= route('projects.installments.destroy', [$project, $inst]) ?>"
                          hx-target="#project-body" hx-swap="outerHTML"
                          hx-confirm="Remove this installment? Payments are kept.">
                        <?= csrf_field() ?> <input type="hidden" name="_method" value="DELETE">
                        <button type="submit" class="btn btn-light btn-sm py-0 text-danger" title="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                </div>
                <form class="collapse" id="editI<?= esc($inst->id) ?>" method="POST" action="<?= route('projects.installments.update', [$project, $inst]) ?>"
                      hx-patch="<?= route('projects.installments.update', [$project, $inst]) ?>"
                      hx-target="#project-body" hx-swap="outerHTML">
                    <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                    <div class="row g-2 pt-2">
                        <div class="col-12">
                            <input type="text" name="label" class="form-control form-control-sm" value="<?= esc($inst->label) ?>" aria-label="Label" required>
                        </div>
                        <div class="col-6">
                            <input type="number" name="amount" class="form-control form-control-sm" value="<?= esc($inst->amount) ?>" min="0.01" step="0.01" aria-label="Amount" required
                                <?= $inst->document ? 'readonly title="It is invoiced already"' : '' ?>>
                        </div>
                        <div class="col-6">
                            <input type="date" name="due_date" class="form-control form-control-sm" value="<?= esc($inst->due_date?->format('Y-m-d')) ?>" aria-label="Due date">
                        </div>
                        <div class="col-12"><button type="submit" class="btn btn-success btn-sm w-100">Save</button></div>
                    </div>
                </form>
            </div>
        <?php endforeach; else: ?>
            <p class="text-muted text-center py-3 mb-0 small">No installment plan yet.</p>
        <?php endif ?>

        <?php if ($project->installments !== []): ?>
            <div class="d-flex justify-content-between px-3 py-2 small">
                <span class="text-muted">Scheduled total</span>
                <span class="fw-semibold"><?= esc($currency) ?> <?= number_format($project->scheduled_total, 2) ?></span>
            </div>
        <?php endif ?>
    </div>
</div>
