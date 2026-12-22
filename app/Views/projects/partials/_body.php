<?php /* The whole swappable project body. HTMX mutations re-render this fragment. */ ?>
<div id="project-body">

    <?php /* ── Header row ─────────────────────────────────────────────── */ ?>
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h4 class="mb-1"><?= esc($project->title) ?></h4>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-soft-<?= esc($project->status_badge) ?> text-capitalize">
                    <?= esc($project->status) ?>
                </span>
                <span class="text-muted">·</span>
                <a href="<?= route('clients.show', $project->client) ?>" class="text-muted small text-decoration-none">
                    <i class="bi bi-person me-1"></i><?= esc($project->client->name) ?>
                </a>
                <?php if ($project->due_date): ?>
                    <span class="text-muted">·</span>
                    <span class="text-muted small"><i class="bi bi-calendar-event me-1"></i>Due <?= esc($project->due_date->format('d M Y')) ?></span>
                <?php endif ?>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php foreach ($project->allowed_transitions as $next): ?>
                <form method="POST" action="<?= route('projects.status', $project) ?>"
                      hx-patch="<?= route('projects.status', $project) ?>"
                      hx-target="#project-body" hx-swap="outerHTML">
                    <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                    <input type="hidden" name="status" value="<?= esc($next) ?>">
                    <button type="submit"
                            class="btn btn-sm <?= $next === 'cancelled' ? 'btn-outline-danger' : 'btn-outline-primary' ?> text-capitalize">
                        <?= esc($next) ?>
                    </button>
                </form>
            <?php endforeach ?>
            <a href="<?= route('projects.edit', $project) ?>"
               hx-get="<?= route('projects.edit', $project) ?>" hx-target="#app-modal-content"
               class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-pencil me-1"></i>Edit
            </a>
        </div>
    </div>

    <?php /* ── Financial summary ──────────────────────────────────────── */ ?>
    <div class="row g-3 mb-3">
        <?php $tiles = [
                ['Project Value', $project->total_value, 'text-primary', 'bi-cash-stack', 'primary'],
                ['Total Costs', $project->total_costs, 'text-danger', 'bi-arrow-down-circle', 'danger'],
                ['Gross Profit', $project->profit, $project->profit >= 0 ? 'text-success' : 'text-danger', 'bi-graph-up-arrow', 'success'],
                ['Balance Due', $project->balance, $project->balance > 0 ? 'text-warning' : 'text-success', 'bi-wallet2', 'warning'],
            ]; ?>
        <?php foreach ($tiles as [$label, $value, $cls, $icon, $tone]): ?>
            <div class="col-6 col-xl-3">
                <div class="card mb-0 stat-tile">
                    <div class="card-body d-flex align-items-center gap-3 py-3">
                        <span class="stat-icon badge-soft-<?= esc($tone) ?>"><i class="bi <?= esc($icon) ?>"></i></span>
                        <div>
                            <p class="text-muted small mb-1"><?= esc($label) ?></p>
                            <h5 class="mb-0 <?= esc($cls) ?>"><?= esc($currency) ?> <?= number_format($value, 2) ?></h5>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach ?>
    </div>

    <?php /* Payment progress */ ?>
    <div class="card mb-4">
        <div class="card-body py-3">
            <div class="d-flex justify-content-between small mb-1">
                <span class="text-muted">Collected <?= esc($currency) ?> <?= number_format($project->total_paid, 2) ?>
                    of <?= esc($currency) ?> <?= number_format($project->gross_value, 2) ?>
                    <?php if ($project->tax_total > 0): ?><span class="text-muted">(incl. VAT)</span><?php endif ?></span>
                <span class="fw-semibold"><?= esc($project->paid_percent) ?>%</span>
            </div>
            <div class="progress" style="height:8px">
                <div class="progress-bar bg-success" role="progressbar"
                     style="width: <?= esc($project->paid_percent) ?>%"></div>
            </div>
            <?php if ($project->tax_total > 0): ?>
                <div class="d-flex justify-content-between small text-muted mt-2">
                    <span>Net <?= esc($currency) ?> <?= number_format($project->total_value, 2) ?>
                        · VAT <?= esc($currency) ?> <?= number_format($project->tax_total, 2) ?></span>
                    <span>Balance <?= esc($currency) ?> <?= number_format($project->balance, 2) ?></span>
                </div>
            <?php endif ?>
        </div>
    </div>

    <div class="row g-4">

        <?php /* ── LEFT COLUMN ────────────────────────────────────────── */ ?>
        <div class="col-lg-8">
            <?= $this->include('projects/partials/_deliverables') ?>
            <?= $this->include('projects/partials/_costs') ?>
        </div>

        <?php /* ── RIGHT COLUMN ───────────────────────────────────────── */ ?>
        <div class="col-lg-4">
            <?= $this->include('projects/partials/_details') ?>
            <?= $this->include('projects/partials/_installments') ?>
            <?= $this->include('projects/partials/_payments') ?>
            <?= $this->include('projects/partials/_files') ?>
            <?= $this->include('projects/partials/_documents') ?>
        </div>
    </div>

    <?php /* Prefill helper for "Record payment" against a specific installment */ ?>
    <script>
        window.prefillPayment = function (opts) {
            const box = document.getElementById('record-payment');
            if (!box) return;
            new bootstrap.Collapse(box, { toggle: false }).show();
            const set = (name, val) => { const el = box.querySelector(`[name="${name}"]`); if (el != null && val != null) el.value = val; };
            if (opts.installment_id) set('installment_id', opts.installment_id);
            if (opts.amount)         set('amount', opts.amount);
            if (opts.kind)           set('kind', opts.kind);
            box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        };
    </script>
</div>
