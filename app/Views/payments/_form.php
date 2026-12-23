<?php
$invoiceId = (string) field_value('document_id', $invoice?->id);
$method    = (string) field_value('method', $methods[$account] ?? 'mpesa');
$withheld  = field_value('withheld');
$state     = [
    'invoice'  => $invoiceId,
    'amount'   => (string) field_value('amount', $amount),
    'withheld' => (string) $withheld,
    'balances' => $balances,
    'account'  => (string) field_value('account_id', $account),
    'method'   => $method,
    'methods'  => $methods,
    'more'     => $withheld > 0 || field_error('withheld') !== null,
];
?>
<div class="row g-3" x-data="<?= esc(json_encode($state)) ?>">
    <?php if ($client === null || $clients !== []): ?>
        <div class="col-12">
            <label class="form-label" for="f-client_id">Who paid? <span class="text-danger">*</span></label>
            <select id="f-client_id" name="client_id" class="form-select<?= invalid('client_id') ?>" required
                    hx-get="<?= route('payments.create') ?>" hx-trigger="change" hx-target="#app-modal-content">
                <option value="">Choose a client …</option>
                <?php foreach ($clients as $id => $name): ?>
                    <option value="<?= esc($id) ?>"<?= $id === $client?->id ? ' selected' : '' ?>><?= esc($name) ?></option>
                <?php endforeach ?>
            </select>
            <?= error_feedback('client_id') ?>
            <?php if ($clients === []): ?><div class="form-text">You have no clients yet. <a href="<?= route('clients.create') ?>">Add the first one</a>.</div><?php endif ?>
        </div>
    <?php else: ?>
        <input type="hidden" name="client_id" value="<?= esc($client->id) ?>">
        <div class="col-12">
            From <strong><?= esc($client->name) ?></strong><?= $project === null ? '' : ' for ' . esc($project->title) ?>
            <?= error_feedback('client_id', 'text-danger small') ?>
        </div>
    <?php endif ?>

    <?php if ($installment !== null): ?>
        <input type="hidden" name="installment_id" value="<?= esc($installment->id) ?>">
        <div class="col-12"><div class="alert alert-info py-2 mb-0">Installment “<?= esc($installment->label) ?>”: <?= money(max(0, $installment->balance)) ?> left</div></div>
    <?php endif ?>

    <?php if ($invoices !== [] && $installment?->document === null): ?>
        <div class="col-12">
            <label class="form-label" for="f-document_id">What for?</label>
            <select id="f-document_id" name="document_id" class="form-select" x-model="invoice" @change="if (balances[invoice]) amount = balances[invoice]">
                <?php foreach ($invoices as $unpaid): ?>
                    <option value="<?= esc($unpaid->id) ?>"<?= (string) $unpaid->id === $invoiceId ? ' selected' : '' ?>>
                        Invoice <?= esc($unpaid->number) ?>: <?= money($balances[$unpaid->id]) ?> to pay<?= $unpaid->is_draft ? ' (not sent yet)' : ($unpaid->is_overdue ? ' (overdue)' : '') ?>
                    </option>
                <?php endforeach ?>
                <option value=""<?= $invoiceId === '' ? ' selected' : '' ?>>No invoice in particular, or a deposit</option>
            </select>
            <div class="form-text" x-show="! invoice" <?= $invoiceId === '' ? '' : 'style="display:none"' ?>>It pays the oldest unpaid invoices first. What is left stays as credit for the next invoice.</div>
        </div>
    <?php elseif ($installment?->document !== null): ?>
        <input type="hidden" name="document_id" value="<?= esc($installment->document->id) ?>">
    <?php elseif ($client !== null): ?>
        <div class="col-12 form-text mt-1">There is no unpaid invoice, so it is kept as a deposit (credit) for the next one.</div>
    <?php endif ?>

    <?php if ($project !== null): ?>
        <input type="hidden" name="project_id" value="<?= esc($project->id) ?>">
    <?php elseif ($projects !== []): ?>
        <div class="col-12" x-show="! invoice" <?= $invoiceId === '' ? '' : 'style="display:none"' ?>>
            <label class="form-label" for="f-project_id">For a project?</label>
            <select id="f-project_id" name="project_id" class="form-select" :disabled="!! invoice">
                <option value="">No</option>
                <?php foreach ($projects as $id => $title): ?><option value="<?= esc($id) ?>"<?= (string) $id === (string) field_value('project_id') ? ' selected' : '' ?>><?= esc($title) ?></option><?php endforeach ?>
            </select>
        </div>
    <?php endif ?>

    <?= field('money', 'amount', 'Amount received', $amount, ['required' => true, 'attributes' => 'min="0.01" x-model="amount"']) ?>
    <?= field('date', 'paid_on', 'Date', date('Y-m-d'), ['required' => true]) ?>
    <?= view('payments/_how', ['accounts' => $accounts, 'account' => $account, 'method' => $method], ['saveData' => false]) ?>
    <?= field('text', 'reference', 'M-Pesa code or reference', null, ['attributes' => 'maxlength="100"']) ?>
    <div class="col-md-6 d-flex align-items-end">
        <?= field('checkbox', 'generate_receipt', 'Make a receipt to send', false, ['col' => 'mb-2']) ?>
    </div>

    <div class="col-12">
        <button type="button" class="btn btn-link btn-sm p-0" @click="more = ! more" x-text="more ? 'Fewer details' : 'More details'">More details</button>
    </div>
    <div class="col-12" x-show="more" <?= $state['more'] ? '' : 'style="display:none"' ?>>
        <div class="row g-3">
            <?= field('money', 'withheld', 'Withholding tax they kept back', null, ['placeholder' => '0.00', 'attributes' => 'min="0" x-model="withheld" @change="if (Number(amount) === balances[invoice]) amount = Math.round((amount - withheld) * 100) / 100"', 'hint' => 'Tax the client paid to KRA in your name. It counts as paid, and you can use it for your own income tax.']) ?>
            <?= field('text', 'certificate', 'Withholding certificate number', null, ['attributes' => 'maxlength="100"']) ?>
            <?= field('textarea', 'notes', 'Notes', null, ['col' => 'col-12', 'rows' => 2]) ?>
        </div>
    </div>
</div>
