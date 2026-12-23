<?php
$org   = current_org();
$known = [];
foreach ($items as $item) {
    $known[strtolower($item['name'])] = array_map(strval(...), array_intersect_key($item, array_flip(['description', 'unit_price', 'unit_cost', 'tax_rate'])));
}
?>
<div class="row g-3" x-data="{ items: <?= esc(json_encode($known, JSON_FORCE_OBJECT)) ?>, fill(form, name) {
        const item = this.items[name.trim().toLowerCase()];
        for (const [field, value] of Object.entries(item ?? {})) if (form.elements[field]) form.elements[field].value = value;
    } }">
    <?= field('select', 'client_id', 'Client', $clientId, ['required' => true, 'options' => $clients, 'empty' => 'Choose …']) ?>
    <?= field('text', 'name', 'Service', $subscription?->name, ['required' => true, 'placeholder' => 'e.g. Website hosting', 'attributes' => 'maxlength="255" list="service-names" autocomplete="off" @change="fill($el.form, $el.value)"']) ?>
    <datalist id="service-names"><?php foreach ($items as $item): ?><option value="<?= esc($item['name']) ?>"><?php endforeach ?></datalist>
    <?= field('textarea', 'description', 'Details on the invoice', $subscription?->description, ['col' => 'col-12', 'rows' => 2]) ?>
    <?= field('money', 'unit_price', $org->vat_registered ? 'Price, before VAT' : 'Price', $subscription?->unit_price, ['required' => true, 'attributes' => 'min="0.01"']) ?>
    <?= field('select', 'period', 'How often', $subscription->period ?? 'month', ['required' => true, 'options' => \App\Libraries\RepeatPeriod::LABELS]) ?>
    <?= field('date', 'next_on', 'Next period starts on', $subscription?->next_on ?? date('Y-m-d'), ['required' => true, 'hint' => 'The first invoice is for the period from this day.']) ?>
    <?= field('number', 'days_before', 'Prepare the invoice', $subscription->days_before ?? 7, ['required' => true, 'attributes' => 'min="0" max="90"', 'hint' => 'Days before that. You check it and send it yourself.']) ?>
    <?= field('number', 'quantity', 'How many', $subscription === null ? 1 : plain_number($subscription->quantity), ['required' => true, 'col' => 'col-6 col-md-3', 'attributes' => 'min="0.01"']) ?>
    <?php if ($org->vat_registered): ?>
        <?= field('number', 'tax_rate', 'VAT in percent', $subscription?->tax_rate, ['col' => 'col-6 col-md-3', 'placeholder' => plain_number($org->default_tax_rate), 'attributes' => 'min="0" max="100"']) ?>
    <?php endif ?>
    <?= field('money', 'unit_cost', 'What one costs you', $subscription?->unit_cost, ['attributes' => 'min="0"', 'hint' => 'For example what you pay for the hosting yourself. Your client never sees this.']) ?>
    <?= field('textarea', 'notes', 'Your own notes', $subscription?->notes, ['col' => 'col-12', 'rows' => 2]) ?>
</div>
