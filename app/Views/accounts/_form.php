<div class="row g-3">
    <?= field('text', 'name', 'Name', $account?->name, ['required' => true, 'placeholder' => 'e.g. KCB business account', 'attributes' => 'maxlength="100"']) ?>
    <?= field('select', 'type', 'Kind', $account->type ?? 'bank', ['required' => true, 'options' => \App\Entities\Account::TYPES]) ?>
    <?php if ($account === null): ?>
        <?= field('money', 'now', 'What is in it now', null, ['placeholder' => '0.00']) ?>
    <?php else: ?>
        <?= field('money', 'opening_balance', 'Starting balance on ' . nice_date($account->opened_on), $account->opening_balance, ['required' => true, 'hint' => 'Only change this if the first balance you entered was wrong.']) ?>
    <?php endif ?>
    <?= field('textarea', 'pay_to', 'How clients pay into it', $account?->pay_to, [
        'col' => 'col-12', 'rows' => 4,
        'placeholder' => "e.g. M-Pesa Paybill 123456\nAccount: your invoice number",
        'hint' => 'Printed on your invoices. Leave it empty if clients should not pay into this account.',
    ]) ?>
</div>
