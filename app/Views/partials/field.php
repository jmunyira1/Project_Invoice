<?php /* One form field: see field() in app_helper.php */ ?>
<?php
$id       = 'f-' . $name;
$common   = 'id="' . esc($id) . '" name="' . esc($name) . '"' . ($o['required'] ? ' required' : '') . ' ' . $o['attributes'];
$required = $o['required'] ? ' <span class="text-danger">*</span>' : '';
$text     = esc((string) $value);
$hint     = $o['hint'] === null ? '' : '<div class="form-text">' . esc($o['hint']) . '</div>';
?>
<div class="<?= esc($o['col']) ?>">
<?php if ($type === 'checkbox'): ?>
    <input type="hidden" name="<?= esc($name) ?>" value="0">
    <div class="form-check">
        <input type="checkbox" class="form-check-input<?= invalid($name) ?>" value="1" <?= $common ?><?= filter_var($value, FILTER_VALIDATE_BOOL) ? ' checked' : '' ?>>
        <label class="form-check-label" for="<?= esc($id) ?>"><?= esc($label) ?></label>
        <?= $hint . error_feedback($name) ?>
    </div>
<?php else: ?>
    <label class="form-label" for="<?= esc($id) ?>"><?= esc($label) . $required ?></label>
    <?php if ($type === 'select'): ?>
        <select class="form-select<?= invalid($name) ?>" <?= $common ?>>
            <?php if ($o['empty'] !== null): ?><option value=""><?= esc($o['empty']) ?></option><?php endif ?>
            <?php foreach ($o['options'] as $key => $option): ?>
                <?php if (is_array($option)): ?>
                    <optgroup label="<?= esc($key) ?>">
                        <?php foreach ($option as $k => $v): ?>
                            <option value="<?= esc($k) ?>"<?= (string) $k === (string) $value ? ' selected' : '' ?>><?= esc($v) ?></option>
                        <?php endforeach ?>
                    </optgroup>
                <?php else: ?>
                    <option value="<?= esc($key) ?>"<?= (string) $key === (string) $value ? ' selected' : '' ?>><?= esc($option) ?></option>
                <?php endif ?>
            <?php endforeach ?>
        </select>
    <?php elseif ($type === 'textarea'): ?>
        <textarea class="form-control<?= invalid($name) ?>" rows="<?= esc($o['rows']) ?>" placeholder="<?= esc($o['placeholder']) ?>" <?= $common ?>><?= $text ?></textarea>
    <?php elseif ($type === 'money'): ?>
        <div class="input-group<?= field_error($name) === null ? '' : ' has-validation' ?>">
            <span class="input-group-text"><?= esc(current_org()->currency) ?></span>
            <input type="number" step="0.01" inputmode="decimal" class="form-control<?= invalid($name) ?>" value="<?= $text ?>" placeholder="<?= esc($o['placeholder']) ?>" <?= $common ?>>
            <?= error_feedback($name) ?>
        </div>
    <?php else: ?>
        <input type="<?= esc($type) ?>" class="form-control<?= invalid($name) ?>" <?= $type === 'file' ? '' : 'value="' . $text . '"' ?> placeholder="<?= esc($o['placeholder']) ?>" <?= $type === 'number' ? 'step="any"' : '' ?> <?= $common ?>>
    <?php endif ?>
    <?= $type === 'money' ? '' : error_feedback($name) ?>
    <?= $hint ?>
<?php endif ?>
</div>
