<?php $foreign = $expense->foreign_amount !== null ?>
<p>
    <strong><?= esc($expense->title) ?></strong>: <?= money($expense->balance) ?> to pay<?= $expense->paid > 0 ? ' of ' . money($expense->amount) : '' ?>.
    <?php if ($foreign): ?><br><span class="text-muted">The price is <?= esc($expense->foreign_currency) ?> <?= number_format($expense->foreign_amount, 2) ?>.</span><?php endif ?>
</p>
<?php if ($expense->supplier?->pay_to): ?>
    <div class="alert alert-info py-2" style="white-space:pre-line"><?= esc($expense->supplier->pay_to) ?></div>
<?php endif ?>
<div class="row g-3">
    <?= field('money', 'amount', $foreign ? 'Shillings that left your account' : 'Amount', $expense->balance, ['required' => true, 'attributes' => 'min="0.01" autofocus']) ?>
    <?= field('select', 'account_id', 'Paid from', $account, ['required' => true, 'options' => $accounts]) ?>
    <?php if ($foreign): ?>
        <?= field('checkbox', 'in_full', 'This pays all of it. The expense gets the amount in shillings that you really paid.', true, ['col' => 'col-12']) ?>
    <?php endif ?>
    <?= field('date', 'paid_on', 'Date', date('Y-m-d'), ['required' => true]) ?>
    <?= field('text', 'reference', 'M-Pesa code or reference', null, ['attributes' => 'maxlength="100"']) ?>
    <?= field('money', 'fee', 'Transaction charges', null, ['placeholder' => '0.00', 'attributes' => 'min="0"', 'hint' => 'What M-Pesa or the bank charged, on top of the amount.']) ?>
    <?php if ($expense->supplier?->isFreelancer() || $expense->category?->code === 'freelancers'): ?>
        <?= field('money', 'withheld', 'Tax kept back for KRA', null, ['placeholder' => '0.00', 'attributes' => 'min="0"', 'hint' => 'Only if you kept back withholding tax. Lower the amount by it: both together settle the expense.']) ?>
    <?php endif ?>
</div>
