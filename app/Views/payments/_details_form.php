<?php $account = $payment->account_id ?? array_key_first($accounts); $method = $payment->method ?>
<p class="text-muted small">The amount cannot be changed. If it is wrong, cancel the payment and record it again.</p>
<div class="row g-3" x-data="<?= esc(json_encode(['account' => (string) field_value('account_id', $account), 'method' => (string) field_value('method', $method), 'methods' => $methods])) ?>">
    <?= view('payments/_how', ['accounts' => $accounts, 'account' => $account, 'method' => $method, 'accountLabel' => $payment->isRefund() ? 'Paid from' : 'Received in'], ['saveData' => false]) ?>
    <?= field('date', 'paid_on', 'Date', $payment->paid_on, ['required' => true]) ?>
    <?= field('text', 'reference', 'M-Pesa code or reference', $payment->reference, ['attributes' => 'maxlength="100"']) ?>
    <?php if ($payment->withheld > 0): ?>
        <?= field('text', 'certificate', 'Withholding certificate number', $payment->certificate, ['attributes' => 'maxlength="100"']) ?>
    <?php endif ?>
    <?= field('textarea', 'notes', 'Notes', $payment->notes, ['col' => 'col-12', 'rows' => 2]) ?>
</div>
