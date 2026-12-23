<?php /* The fields of a client: $client, or null for a new one */ ?>
<div class="row g-3">
    <?= field('text', 'name', 'Name', $client?->name, ['required' => true, 'col' => 'col-12', 'placeholder' => 'A company or a person', 'attributes' => 'maxlength="255" autofocus']) ?>
    <?= field('tel', 'phone', 'Phone (WhatsApp)', $client?->phone, ['placeholder' => '07XX XXX XXX', 'attributes' => 'maxlength="50"']) ?>
    <?= field('email', 'email', 'Email', $client?->email, ['attributes' => 'maxlength="255"']) ?>
    <?= field('text', 'kra_pin', 'KRA PIN', $client?->kra_pin, ['placeholder' => 'e.g. P051234567X', 'attributes' => 'maxlength="20"', 'hint' => 'Businesses need it on the invoice.']) ?>
    <?= field('textarea', 'address', 'Address', $client?->address, ['col' => 'col-12', 'rows' => 2]) ?>
</div>
