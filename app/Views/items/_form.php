<?php $org = current_org() ?>
<div class="row g-3" x-data="{ type: '<?= esc((string) field_value('type', $item->type ?? 'service'), 'js') ?>' }">
    <div class="col-12">
        <div class="btn-group" role="group" aria-label="Kind">
            <?php foreach (\App\Entities\Item::TYPES as $value => $label): ?>
                <input type="radio" class="btn-check" name="type" id="item-<?= $value ?>" value="<?= $value ?>" x-model="type"<?= field_value('type', $item->type ?? 'service') === $value ? ' checked' : '' ?>>
                <label class="btn btn-outline-primary btn-sm" for="item-<?= $value ?>"><?= $label ?></label>
            <?php endforeach ?>
        </div>
    </div>
    <?= field('text', 'name', 'Name', $item?->name, ['required' => true, 'col' => 'col-12', 'placeholder' => 'e.g. Website hosting, HP laptop 15"', 'attributes' => 'maxlength="255" autofocus']) ?>
    <?= field('textarea', 'description', 'Details on the invoice', $item?->description, ['col' => 'col-12', 'rows' => 2]) ?>
    <?= field('money', 'unit_price', $org->vat_registered ? 'Price for one, before VAT' : 'Price for one', $item?->unit_price, ['required' => true, 'attributes' => 'min="0"']) ?>
    <?= field('money', 'unit_cost', 'What one costs you', $item?->unit_cost, ['attributes' => 'min="0"', 'hint' => 'Your client never sees this. It shows what you earn on it.']) ?>
    <?php if ($org->vat_registered): ?>
        <?= field('number', 'tax_rate', 'VAT in percent', $item?->tax_rate, ['placeholder' => plain_number($org->default_tax_rate), 'attributes' => 'min="0" max="100"', 'hint' => 'Leave it empty for your usual rate.']) ?>
    <?php endif ?>
</div>
