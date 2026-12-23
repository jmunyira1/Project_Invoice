<?php /* The pop-up "New document" on a project's page */ ?>
<?php
$left         = $project->left_to_invoice;
$installments = array_filter($project->installments, static fn ($i): bool => $i->document === null && $i->balance > 0);
$first        = $project->invoices === [];
?>
<form method="GET" action="<?= route('documents.create') ?>" x-data="{ type: 'invoice', part: '<?= $left > 0 ? 'rest' : 'all' ?>' }">
    <div class="modal-header">
        <h5 class="modal-title"><?= icon('file-earmark-plus', 'me-2') ?>New Document</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <div class="modal-body">
        <input type="hidden" name="project_id" value="<?= esc($project->id) ?>">
        <div class="btn-group mb-3 w-100" role="group" aria-label="Kind of document">
            <?php foreach (['invoice' => 'Invoice', 'quote' => 'Quote', 'delivery_note' => 'Delivery note'] as $value => $label): ?>
                <input type="radio" class="btn-check" name="type" id="type-<?= $value ?>" value="<?= $value ?>" x-model="type"<?= $value === 'invoice' ? ' checked' : '' ?>>
                <label class="btn btn-outline-primary" for="type-<?= $value ?>"><?= $label ?></label>
            <?php endforeach ?>
        </div>
        <div x-show="type === 'invoice'">
            <div class="form-check mb-2">
                <input type="radio" class="form-check-input" name="part" id="part-rest" value="rest" x-model="part"<?= $left > 0 ? ' checked' : ' disabled' ?>>
                <label class="form-check-label" for="part-rest">
                    <?= $first ? 'The whole project' : 'What is not invoiced yet' ?>: <strong><?= money(max(0, $left)) ?></strong><?= $project->tax_total > 0 ? ' before VAT' : '' ?>
                </label>
            </div>
            <div class="form-check mb-2">
                <input type="radio" class="form-check-input" name="part" id="part-percent" value="percent" x-model="part">
                <label class="form-check-label" for="part-percent"><?= $first ? 'A deposit' : 'A part' ?>, in percent of <?= money($project->total_value) ?></label>
                <div class="input-group input-group-sm mt-1" style="max-width:10rem" x-show="part === 'percent'">
                    <input type="number" name="value" class="form-control" value="50" min="0.01" max="100" step="0.01" inputmode="decimal" aria-label="Percent" :disabled="part !== 'percent'">
                    <span class="input-group-text">%</span>
                </div>
            </div>
            <div class="form-check mb-2">
                <input type="radio" class="form-check-input" name="part" id="part-amount" value="amount" x-model="part">
                <label class="form-check-label" for="part-amount"><?= $first ? 'A deposit' : 'A part' ?>, as an amount<?= $project->tax_total > 0 ? ' before VAT' : '' ?></label>
                <div class="input-group input-group-sm mt-1" style="max-width:14rem" x-show="part === 'amount'">
                    <span class="input-group-text"><?= esc(current_org()->currency) ?></span>
                    <input type="number" name="value" class="form-control" min="0.01" step="0.01" inputmode="decimal" aria-label="Amount" :disabled="part !== 'amount'" :required="part === 'amount'">
                </div>
            </div>
            <?php if ($installments !== []): ?>
                <div class="form-check mb-2">
                    <input type="radio" class="form-check-input" name="part" id="part-installment" value="installment" x-model="part">
                    <label class="form-check-label" for="part-installment">An installment of the plan</label>
                    <select name="installment_id" class="form-select form-select-sm mt-1" aria-label="Installment" x-show="part === 'installment'" :disabled="part !== 'installment'">
                        <?php foreach ($installments as $installment): ?>
                            <option value="<?= esc($installment->id) ?>"><?= esc($installment->label) ?>: <?= money($installment->amount) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
            <?php endif ?>
        </div>
        <p class="form-text mb-0">You can still change everything on the next page.</p>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="submit" class="btn btn-primary">Continue</button>
    </div>
</form>
