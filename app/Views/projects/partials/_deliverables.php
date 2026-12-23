<?php /* Deliverables */ ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0"><i class="bi bi-list-check me-2"></i>Deliverables</h6>
        <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#addDeliverable">
            <i class="bi bi-plus-lg me-1"></i>Add
        </button>
    </div>

    <div class="collapse border-bottom bg-body-tertiary" id="addDeliverable">
        <form class="p-3" method="POST" action="<?= route('projects.deliverables.store', $project) ?>"
              hx-post="<?= route('projects.deliverables.store', $project) ?>"
              hx-target="#project-body" hx-swap="outerHTML">
            <?= csrf_field() ?>
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small">Name *</label>
                    <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. Logo design" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Description</label>
                    <input type="text" name="description" class="form-control form-control-sm" placeholder="Optional">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Qty *</label>
                    <input type="number" name="quantity" class="form-control form-control-sm" value="1" min="0.01" step="0.01" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Unit Price *</label>
                    <input type="number" name="unit_price" class="form-control form-control-sm" value="0" min="0" step="0.01" required>
                </div>
                <div class="col-md-1">
                    <label class="form-label small" title="Leave blank to use the org default VAT rate">Tax %</label>
                    <input type="number" name="tax_rate" class="form-control form-control-sm" min="0" max="100" step="0.01" placeholder="def">
                </div>
                <div class="col-md-1">
                    <button type="submit" class="btn btn-success btn-sm w-100">Save</button>
                </div>
            </div>
        </form>
    </div>

    <div class="card-body p-0">
        <?php if ($project->deliverables === []): ?>
            <p class="text-muted text-center py-4 mb-0 small">No deliverables yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-clean align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th class="d-none d-md-table-cell">Description</th>
                        <th class="text-end d-none d-md-table-cell">Qty</th>
                        <th class="text-end d-none d-md-table-cell">Unit Price</th>
                        <th class="text-end">Total</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($project->deliverables as $d): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold"><?= esc($d->name) ?></span>
                                <div class="text-muted small d-md-none"><?= plain_number($d->quantity) ?> × <?= number_format($d->unit_price, 2) ?></div>
                            </td>
                            <td class="text-muted small d-none d-md-table-cell"><?= esc($d->description ?? '—') ?></td>
                            <td class="text-end d-none d-md-table-cell"><?= plain_number($d->quantity) ?></td>
                            <td class="text-end text-nowrap d-none d-md-table-cell"><?= number_format($d->unit_price, 2) ?></td>
                            <td class="text-end text-nowrap fw-semibold"><?= number_format($d->total_price, 2) ?></td>
                            <td class="text-end text-nowrap">
                                <button class="btn btn-light btn-sm" data-bs-toggle="collapse"
                                        data-bs-target="#editD<?= esc($d->id) ?>" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="<?= route('projects.deliverables.destroy', [$project, $d]) ?>"
                                      class="d-inline"
                                      hx-delete="<?= route('projects.deliverables.destroy', [$project, $d]) ?>"
                                      hx-target="#project-body" hx-swap="outerHTML"
                                      hx-confirm="Remove this deliverable?">
                                    <?= csrf_field() ?> <input type="hidden" name="_method" value="DELETE">
                                    <button type="submit" class="btn btn-light btn-sm text-danger" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <tr class="collapse" id="editD<?= esc($d->id) ?>">
                            <td colspan="6" class="bg-body-tertiary">
                                <form method="POST" action="<?= route('projects.deliverables.update', [$project, $d]) ?>"
                                      hx-patch="<?= route('projects.deliverables.update', [$project, $d]) ?>"
                                      hx-target="#project-body" hx-swap="outerHTML">
                                    <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-3">
                                            <input type="text" name="name" class="form-control form-control-sm" value="<?= esc($d->name) ?>" required>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="text" name="description" class="form-control form-control-sm" value="<?= esc($d->description) ?>">
                                        </div>
                                        <div class="col-md-2">
                                            <input type="number" name="quantity" class="form-control form-control-sm" value="<?= esc($d->quantity) ?>" min="0.01" step="0.01" required>
                                        </div>
                                        <div class="col-md-2">
                                            <input type="number" name="unit_price" class="form-control form-control-sm" value="<?= esc($d->unit_price) ?>" min="0" step="0.01" required>
                                        </div>
                                        <div class="col-md-1">
                                            <input type="number" name="tax_rate" class="form-control form-control-sm" value="<?= esc($d->tax_rate) ?>" min="0" max="100" step="0.01" placeholder="def" title="Tax %; blank = org default">
                                        </div>
                                        <div class="col-md-1">
                                            <button type="submit" class="btn btn-success btn-sm w-100">Save</button>
                                        </div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                    <tfoot>
                    <tr>
                        <th>Total</th>
                        <th class="d-none d-md-table-cell" colspan="3"></th>
                        <th class="text-end text-nowrap text-primary"><?= number_format($project->deliverables_total, 2) ?></th>
                        <th></th>
                    </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif ?>
    </div>
</div>
