<?php $account = $payment->account_id ?? array_key_first($accounts); $method = $methods[$account] ?? 'mpesa'; $left = $payment->amount - $payment->refunded ?>
<p>
    They paid <?= money($payment->amount) ?> on <?= nice_date($payment->paid_on) ?>.
    <?= $payment->credit > 0 ? money($payment->credit) . ' of it is not used for an invoice.' : 'All of it was used for invoices, so what you give back is owed again. Cancel the invoice first if they do not have to pay it.' ?>
</p>
<div class="row g-3" x-data="<?= esc(json_encode(['account' => (string) field_value('account_id', $account), 'method' => (string) field_value('method', $method), 'methods' => $methods])) ?>">
    <?= field('money', 'amount', 'Amount given back', $payment->credit > 0 ? min($payment->credit, $left) : $left, ['required' => true, 'attributes' => 'min="0.01" max="' . esc($left) . '"']) ?>
    <?= field('date', 'paid_on', 'Date', date('Y-m-d'), ['required' => true]) ?>
    <?= view('payments/_how', ['accounts' => $accounts, 'account' => $account, 'method' => $method, 'accountLabel' => 'Paid from'], ['saveData' => false]) ?>
    <?= field('text', 'reference', 'M-Pesa code or reference', null, ['attributes' => 'maxlength="100"']) ?>
    <?= field('text', 'notes', 'Why', null, ['placeholder' => 'e.g. order cancelled']) ?>
</div>
