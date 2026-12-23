<p>According to your records there should be <strong><?= money($account->balance) ?></strong> in <?= esc($account->name) ?>. What is really there?</p>
<div class="row g-3">
    <?= field('money', 'real', 'Real balance now', null, ['required' => true, 'attributes' => 'autofocus']) ?>
    <?= field('text', 'note', 'Note', null, ['placeholder' => 'If you know why it is different', 'attributes' => 'maxlength="255"']) ?>
</div>
<p class="text-muted small mt-3 mb-0">
    If it is different, first look for a payment, expense or charge you did not record yet, and record that.
    What you cannot explain is saved as a correction, so that the balance is right again.
</p>
