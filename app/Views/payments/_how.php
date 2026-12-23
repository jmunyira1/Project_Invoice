<?php /* Which account, and how: $accounts, $account, $methods (by account), $method, and maybe $accountLabel */ ?>
<div class="col-md-6">
    <label class="form-label" for="f-account_id"><?= esc($accountLabel ?? 'Received in') ?> <span class="text-danger">*</span></label>
    <select id="f-account_id" name="account_id" class="form-select<?= invalid('account_id') ?>" required x-model="account" @change="method = methods[account]">
        <?php foreach ($accounts as $id => $name): ?>
            <option value="<?= esc($id) ?>"<?= (string) $id === (string) field_value('account_id', $account) ? ' selected' : '' ?>><?= esc($name) ?></option>
        <?php endforeach ?>
    </select>
    <?= error_feedback('account_id') ?>
</div>
<div class="col-md-6">
    <label class="form-label" for="f-method">How <span class="text-danger">*</span></label>
    <select id="f-method" name="method" class="form-select<?= invalid('method') ?>" required x-model="method">
        <?php foreach (\App\Entities\Payment::METHODS as $key => $label): ?>
            <option value="<?= esc($key) ?>"<?= $key === field_value('method', $method) ? ' selected' : '' ?>><?= esc($label) ?></option>
        <?php endforeach ?>
    </select>
    <?= error_feedback('method') ?>
</div>
