<?php /* A table of expenses: $expenses, and maybe $without ('supplier' or 'project': a column that says nothing here) */ ?>
<?php
$without ??= null;
$status    = static fn (\App\Entities\Expense $expense): string => '<span class="badge badge-soft-' . esc($expense->status_badge) . '">' . esc($expense->status_label) . '</span>'
    . ($expense->balance > 0 ? ' ' . modal_link(route('expenses.pay', $expense), 'Pay', 'btn btn-success btn-sm py-0 ms-1') : '');
?>
<?php if ($expenses === []): ?>
    <?= view('partials/empty', ['icon' => 'receipt', 'text' => $emptyText ?? 'No expenses here.', 'button' => $button ?? ''], ['saveData' => false]) ?>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-clean table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>What</th>
                <th class="d-none d-md-table-cell">Category</th>
                <th class="d-none d-sm-table-cell">Date</th>
                <th class="text-end">Amount</th>
                <th class="d-none d-sm-table-cell">Status</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($expenses as $expense): ?>
                <tr class="<?= $expense->voided_at ? 'text-decoration-line-through opacity-50' : '' ?>">
                    <td>
                        <a href="<?= route('expenses.show', $expense) ?>" class="fw-semibold"><?= esc($expense->title) ?></a>
                        <?php if ($expense->receipt_path): ?><?= icon('paperclip', 'text-muted ms-1') ?><?php endif ?>
                        <div class="text-muted small">
                            <?= esc(implode(' · ', array_filter([
                                $without === 'supplier' ? null : $expense->supplier?->name,
                                $without === 'project' ? null : $expense->project?->title,
                            ]))) ?>
                        </div>
                        <div class="text-muted small d-sm-none"><?= nice_date($expense->incurred_on) ?></div>
                        <?php if ($expense->balance > 0 && $expense->due_on): ?><div class="small d-sm-none <?= $expense->is_overdue ? 'text-danger' : 'text-muted' ?>">Pay by <?= nice_date($expense->due_on) ?></div><?php endif ?>
                    </td>
                    <td class="text-muted small d-none d-md-table-cell"><?= esc($expense->category->name ?? 'None') ?></td>
                    <td class="text-muted small text-nowrap d-none d-sm-table-cell">
                        <?= nice_date($expense->incurred_on) ?>
                        <?php if ($expense->balance > 0 && $expense->due_on): ?><div class="<?= $expense->is_overdue ? 'text-danger' : '' ?>">Pay by <?= nice_date($expense->due_on) ?></div><?php endif ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= number_format($expense->amount, 2) ?>
                        <?php if ($expense->balance > 0 && $expense->paid > 0): ?><div class="text-muted small"><?= number_format($expense->balance, 2) ?> left</div><?php endif ?>
                        <div class="d-sm-none"><?= $status($expense) ?></div>
                    </td>
                    <td class="text-nowrap d-none d-sm-table-cell"><?= $status($expense) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
<?php endif ?>
