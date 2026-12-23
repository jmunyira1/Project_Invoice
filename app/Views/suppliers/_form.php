<div class="row g-3">
    <?= field('text', 'name', 'Name', $supplier?->name, ['required' => true, 'attributes' => 'maxlength="150" autofocus']) ?>
    <?= field('select', 'type', 'Kind', $supplier->type ?? 'supplier', ['required' => true, 'options' => \App\Entities\Supplier::TYPES]) ?>
    <?= field('tel', 'phone', 'Phone', $supplier?->phone, ['placeholder' => '07XX XXX XXX']) ?>
    <?= field('email', 'email', 'Email', $supplier?->email) ?>
    <?= field('text', 'kra_pin', 'KRA PIN', $supplier?->kra_pin, ['placeholder' => 'e.g. A012345678Z', 'attributes' => 'maxlength="20"']) ?>
    <?= field('textarea', 'pay_to', 'How to pay them', $supplier?->pay_to, ['col' => 'col-12', 'rows' => 2, 'placeholder' => 'Till or Paybill number, bank account …', 'hint' => 'Shown to you when you pay them.']) ?>
    <?= field('textarea', 'notes', 'Notes', $supplier?->notes, ['col' => 'col-12', 'rows' => 2]) ?>
</div>
