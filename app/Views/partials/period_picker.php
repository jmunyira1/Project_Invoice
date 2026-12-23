<?php /* Choose the dates of a list or report: $period, and maybe $keep (other query fields) */ ?>
<form method="GET" class="d-flex flex-wrap align-items-center gap-2 mw-100" x-data="{ choice: '<?= esc($period->choice, 'js') ?>' }">
    <?php foreach ($keep ?? [] as $name => $value): ?>
        <input type="hidden" name="<?= esc($name) ?>" value="<?= esc((string) $value) ?>">
    <?php endforeach ?>
    <select name="period" class="form-select form-select-sm w-auto" aria-label="Period" x-model="choice"
            @change="choice === 'custom' || $el.form.submit()">
        <?php foreach (\App\Libraries\Period::CHOICES as $choice => $label): ?>
            <option value="<?= esc($choice) ?>"<?= $choice === $period->choice ? ' selected' : '' ?>><?= esc($label) ?></option>
        <?php endforeach ?>
    </select>
    <?php /* Two elements: d-flex would win from x-show */ ?>
    <div class="mw-100" x-show="choice === 'custom'" <?= $period->choice === 'custom' ? '' : 'style="display:none"' ?>>
        <div class="d-flex align-items-center gap-2">
            <input type="date" name="from" class="form-control form-control-sm" value="<?= esc($period->from) ?>" aria-label="From">
            <input type="date" name="to" class="form-control form-control-sm" value="<?= esc($period->to) ?>" aria-label="To">
            <button type="submit" class="btn btn-primary btn-sm">Show</button>
        </div>
    </div>
</form>
