<?php
$paid     = field_value('paid', $expense === null || $payment !== null ? 'now' : 'later');
$category = field_value('category_id', $expense?->category_id);
$foreign  = field_value('foreign_amount', $expense?->foreign_amount);
// Only filled in when it is another day than the expense's own date.
$paidOn   = $payment === null ? ($expense === null ? null : date('Y-m-d')) : ($payment->paid_on->equals($expense->incurred_on) ? null : $payment->paid_on);
$more     = $expense?->reference || $expense?->notes || $expense?->tax_amount
    || array_intersect(['tax_amount', 'reference', 'notes', 'repeat'], array_keys(validation_errors())) !== [];
?>
<div class="row g-3" x-data="{ paid: '<?= esc((string) $paid, 'js') ?>', category: '<?= esc((string) $category, 'js') ?>', foreign: <?= $foreign ? 'true' : 'false' ?>, more: <?= $more ? 'true' : 'false' ?> }">
    <?php if ($document !== null): ?>
        <div class="col-12">
            <input type="hidden" name="document_id" value="<?= esc(field_value('document_id', $document->id)) ?>">
            <div class="alert alert-info py-2 mb-0">Bought for <?= esc($document->type_label) ?> <?= esc($document->number) ?>, <?= esc($document->client->name) ?></div>
        </div>
    <?php endif ?>

    <?= field('text', 'title', 'What did you pay for?', $expense?->title, ['required' => true, 'col' => 'col-12', 'placeholder' => 'e.g. Domain renewal, 2 laptops, internet for December', 'attributes' => 'maxlength="255" autofocus']) ?>
    <?= field('text', 'supplier', 'Paid to', $supplier?->name, ['placeholder' => 'Shop, company or person', 'attributes' => 'list="supplier-names" maxlength="150" autocomplete="off"', 'hint' => 'Pick a name, or type a new one.']) ?>
    <datalist id="supplier-names">
        <?php foreach ($suppliers as $name): ?><option value="<?= esc($name) ?>"><?php endforeach ?>
    </datalist>
    <?= field('select', 'category_id', 'Category', $expense?->category_id, ['required' => true, 'options' => $categories, 'empty' => 'Choose …', 'attributes' => 'x-model="category"']) ?>
    <?= field('money', 'amount', 'Amount', $expense?->amount, ['required' => true, 'attributes' => 'min="0.01"', 'hint' => 'In shillings, everything included, without M-Pesa charges.']) ?>
    <?= field('date', 'incurred_on', 'Date', $expense?->incurred_on ?? date('Y-m-d'), ['required' => true]) ?>

    <div class="col-12">
        <div class="form-check form-check-inline">
            <input type="checkbox" class="form-check-input" id="f-is-foreign" x-model="foreign">
            <label class="form-check-label" for="f-is-foreign">The price is in dollars or another currency</label>
        </div>
        <div class="row g-2 mt-1" x-show="foreign" <?= $foreign ? '' : 'style="display:none"' ?>>
            <div class="col-4 col-md-3">
                <select name="foreign_currency" class="form-select<?= invalid('foreign_currency') ?>" aria-label="Currency">
                    <?php foreach (\App\Controllers\Expenses::CURRENCIES as $code): ?>
                        <option<?= $code === field_value('foreign_currency', $expense->foreign_currency ?? 'USD') ? ' selected' : '' ?>><?= esc($code) ?></option>
                    <?php endforeach ?>
                </select>
            </div>
            <div class="col-8 col-md-5">
                <input type="number" step="0.01" min="0.01" inputmode="decimal" name="foreign_amount" class="form-control<?= invalid('foreign_amount') ?>"
                       aria-label="Price in that currency" placeholder="Price in that currency" value="<?= esc((string) $foreign) ?>" :disabled="! foreign">
                <?= error_feedback('foreign_amount') ?>
            </div>
            <div class="col-12 form-text mt-1">Enter above the shillings that left your account. If you have not paid yet, enter your best guess: it is corrected when you pay.</div>
        </div>
    </div>

    <?php if ($withPayment): ?>
        <div class="col-12">
            <div class="border rounded p-3">
                <div class="btn-group mb-3" role="group" aria-label="Paid?">
                    <?php foreach (['now' => 'Paid already', 'later' => 'Pay later'] as $value => $label): ?>
                        <input type="radio" class="btn-check" name="paid" id="paid-<?= $value ?>" value="<?= $value ?>" x-model="paid"<?= $paid === $value ? ' checked' : '' ?>>
                        <label class="btn btn-outline-primary btn-sm" for="paid-<?= $value ?>"><?= $label ?></label>
                    <?php endforeach ?>
                </div>
                <div class="row g-3" x-show="paid === 'now'" <?= $paid === 'now' ? '' : 'style="display:none"' ?>>
                    <?= field('select', 'account_id', 'Paid from', $payment === null ? $account : ($payment->account_id ?? 'own'), ['options' => $accounts]) ?>
                    <?= field('text', 'payment_reference', 'M-Pesa code or reference', $payment?->reference, ['attributes' => 'maxlength="100"']) ?>
                    <?= field('money', 'fee', 'Transaction charges', $payment?->fee ?: null, ['placeholder' => '0.00', 'attributes' => 'min="0"', 'hint' => 'What M-Pesa or the bank charged for sending it.']) ?>
                    <?= field('date', 'paid_on', 'Paid on', $paidOn, ['hint' => 'Only if it was another day than the date above.']) ?>
                    <div class="col-md-6" x-show="category === '<?= esc((string) $freelancers, 'js') ?>'" <?= (string) $category === (string) $freelancers ? '' : 'style="display:none"' ?>>
                        <?= field('money', 'withheld', 'Tax kept back for KRA', $payment?->withheld ?: null, ['col' => '', 'placeholder' => '0.00', 'attributes' => 'min="0"', 'hint' => 'Only if you kept back withholding tax: part of the amount that you pay to KRA instead of to them.']) ?>
                    </div>
                </div>
                <div class="row g-3" x-show="paid === 'later'" <?= $paid === 'later' ? '' : 'style="display:none"' ?>>
                    <?= field('date', 'due_on', 'Pay by', $expense?->due_on) ?>
                </div>
            </div>
        </div>
    <?php endif ?>

    <?= field('select', 'project_id', 'For a project', $projectId, ['options' => $projects, 'empty' => 'No, for the business in general']) ?>
    <?= field('text', 'etims_number', 'KRA (eTIMS) invoice number', $expense?->etims_number, ['attributes' => 'maxlength="100"', 'hint' => 'From their KRA invoice. You need one to count the expense for your income tax.']) ?>
    <?= field('file', 'receipt', 'Receipt (photo or PDF)', null, ['col' => 'col-12', 'attributes' => 'accept="image/*,application/pdf"', 'hint' => $expense?->receipt_name ? "Now: {$expense->receipt_name}. A new file replaces it." : null]) ?>

    <div class="col-12">
        <button type="button" class="btn btn-link btn-sm p-0" @click="more = ! more" x-text="more ? 'Fewer details' : 'More details'">More details</button>
    </div>
    <div class="col-12" x-show="more" <?= $more ? '' : 'style="display:none"' ?>>
        <div class="row g-3">
            <?= field('text', 'reference', 'Their invoice or receipt number', $expense?->reference, ['attributes' => 'maxlength="100"']) ?>
            <?php if (current_org()->vat_registered): ?>
                <?= field('money', 'tax_amount', 'VAT in it that you can claim back', $expense?->tax_amount, ['attributes' => 'min="0"']) ?>
            <?php endif ?>
            <?php if ($expense === null): ?>
                <?= field('select', 'repeat', 'Comes back', null, ['options' => \App\Libraries\RepeatPeriod::LABELS, 'empty' => 'No, only once', 'hint' => 'Then it is added by itself a week before it is due.']) ?>
            <?php endif ?>
            <?= field('textarea', 'notes', 'Notes', $expense?->notes, ['col' => 'col-12', 'rows' => 2]) ?>
        </div>
    </div>
</div>
