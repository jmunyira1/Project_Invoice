<?php if ($accounts === [] || ($direction === 'both' && count($accounts) < 2)): ?>
    <p class="mb-0">You need <?= $direction === 'both' ? 'two accounts' : 'an account' ?> for this.</p>
<?php endif ?>
<div class="row g-3" x-data="{ type: '<?= esc((string) field_value('type', $type), 'js') ?>' }">
    <?php if (count($types) > 1): ?>
        <div class="col-12">
            <label class="form-label" for="f-type">What is it?</label>
            <select id="f-type" name="type" class="form-select<?= invalid('type') ?>" x-model="type">
                <?php foreach ($types as $key => [$label]): ?>
                    <option value="<?= esc($key) ?>"<?= $key === field_value('type', $type) ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
            <?php foreach ($types as $key => [, , $explanation]): ?>
                <div class="form-text" x-show="type === '<?= esc($key, 'js') ?>'" <?= $key === field_value('type', $type) ? '' : 'style="display:none"' ?>><?= esc($explanation) ?></div>
            <?php endforeach ?>
        </div>
    <?php else: ?>
        <input type="hidden" name="type" value="<?= esc(array_key_first($types)) ?>">
    <?php endif ?>

    <?php if ($direction !== 'in'): ?>
        <?= field('select', 'from_account_id', 'From', $from, ['required' => true, 'options' => $accounts]) ?>
    <?php endif ?>
    <?php if ($direction !== 'out'): ?>
        <?= field('select', 'to_account_id', 'To', $direction === 'both' ? (array_keys($accounts)[1] ?? null) : null, ['required' => true, 'options' => $accounts]) ?>
    <?php endif ?>
    <?= field('money', 'amount', 'Amount', null, ['required' => true, 'attributes' => 'min="0.01"']) ?>
    <?= field('date', 'moved_on', 'Date', date('Y-m-d'), ['required' => true]) ?>
    <?php if ($direction !== 'in'): ?>
        <?= field('money', 'fee', 'Transaction charges', null, ['placeholder' => '0.00', 'attributes' => 'min="0"', 'hint' => 'M-Pesa or bank charges on top of the amount.']) ?>
    <?php endif ?>
    <?= field('text', 'reference', 'Reference', null, ['placeholder' => 'M-Pesa code …', 'attributes' => 'maxlength="100"']) ?>
    <?= field('text', 'description', 'Note', null, ['col' => 'col-12', 'attributes' => 'maxlength="255"']) ?>
</div>
