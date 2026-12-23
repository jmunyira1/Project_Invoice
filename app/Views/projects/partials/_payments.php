<?php /* Payments */ ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0"><i class="bi bi-cash-coin me-2"></i>Payments</h6>
        <?= modal_link(route('payments.create', ['project_id' => $project->id]), '', 'btn btn-success btn-sm', 'plus-lg', 'Record a payment') ?>
    </div>
    <div class="card-body p-0">
        <?php if ($project->payments === []): ?>
            <p class="text-muted text-center py-3 mb-0 small">No payments recorded.</p>
        <?php else: ?>
            <?php foreach ($project->payments as $payment): ?>
                <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                    <div>
                        <a href="<?= route('payments.show', $payment) ?>" class="fw-semibold small <?= $payment->isRefund() ? 'text-danger' : '' ?>"><?= $payment->isRefund() ? '−' : '' ?><?= esc($currency) ?> <?= number_format($payment->amount, 2) ?></a>
                        <span class="badge badge-soft-<?= esc($payment->kind_badge) ?> ms-1"><?= esc($payment->kind_label) ?></span>
                        <div class="text-muted" style="font-size:.72rem">
                            <?= esc($payment->method_label) ?> · <?= esc($payment->paid_on->format('d M Y')) ?>
                            <?php if ($payment->reference): ?> · <?= esc($payment->reference) ?> <?php endif ?>
                            <?php if ($payment->withheld > 0): ?> · and <?= number_format($payment->withheld, 2) ?> tax they kept back<?php endif ?>
                        </div>
                    </div>
                </div>
            <?php endforeach ?>
            <div class="d-flex justify-content-between px-3 py-2 small">
                <span class="text-muted">Total paid</span>
                <span class="fw-semibold text-success"><?= esc($currency) ?> <?= number_format($project->total_paid, 2) ?></span>
            </div>
        <?php endif ?>
    </div>
</div>
