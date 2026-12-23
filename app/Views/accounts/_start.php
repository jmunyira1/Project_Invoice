<p>Look at your M-Pesa balance, your bank app and your cash, and enter what is there <strong>right now</strong>. Leave an account at 0 if you do not use it.</p>
<div class="row g-3">
    <?php foreach ($accounts as $account): ?>
        <?= field('money', "now_{$account->id}", $account->name, current_org()->money_since === null ? null : $account->balance, ['placeholder' => '0.00']) ?>
    <?php endforeach ?>
</div>
<p class="text-muted small mt-3 mb-0">Payments and expenses from before today stay in your records, but they do not change these balances.</p>
