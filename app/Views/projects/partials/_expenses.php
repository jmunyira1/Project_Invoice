<?php /* What was spent on the project */ ?>
<?php $add = modal_link(route('expenses.create', ['project_id' => $project->id]), 'Add', 'btn btn-outline-secondary btn-sm', 'plus-lg') ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <div>
            <h6 class="mb-0"><i class="bi bi-receipt me-2"></i>Expenses</h6>
            <small class="text-muted">Not visible on client documents</small>
        </div>
        <?= $add ?>
    </div>
    <div class="card-body p-0">
        <?php if ($project->expenses === []): ?>
            <p class="text-muted text-center py-4 mb-0 small">Nothing spent on this project yet.</p>
        <?php else: ?>
            <?= view('expenses/_list', ['expenses' => $project->expenses, 'without' => 'project'], ['saveData' => false]) ?>
            <div class="d-flex justify-content-between px-3 py-2 small">
                <span class="text-muted">Total</span>
                <span class="fw-semibold text-danger"><?= esc($currency) ?> <?= number_format($project->total_costs, 2) ?></span>
            </div>
        <?php endif ?>
    </div>
</div>
