<?= $this->extend('layouts/app') ?>

<?php
$typeLabel = \App\Entities\Document::TYPES[$type];
$title     = $document === null ? "New {$typeLabel}" : "Edit {$typeLabel} {$document->number}";
$org       = current_org();
$prices    = $type !== 'delivery_note';
$vat       = $prices && $org->vat_registered;
$value     = static fn (string $name): string => (string) field_value($name, $values[$name] ?? '');
$state     = [
    'client'       => $value('client_id'),
    'project'      => $value('project_id'),
    'projects'     => array_map(static fn (array $p): array => ['id' => (string) $p['id'], 'title' => $p['title'], 'client' => (string) $p['client_id']], $projects),
    'items'        => array_map(static fn (array $i): array => [
        'id' => (string) $i['id'], 'name' => $i['name'], 'description' => (string) $i['description'], 'unit_price' => $i['unit_price'],
        'unit_cost' => (string) $i['unit_cost'], 'tax_rate' => (string) $i['tax_rate'],
    ], $items),
    'lines'        => array_values(array_map(static fn (array $line): array => array_map(strval(...), array_intersect_key($line, array_flip(['name', 'description', 'quantity', 'unit_price', 'unit_cost', 'tax_rate', 'item_id', 'subscription_id'])))
        + ['name' => '', 'description' => '', 'quantity' => '1', 'unit_price' => '', 'unit_cost' => '', 'tax_rate' => '', 'item_id' => '', 'subscription_id' => ''], array_filter(is_array($lines) ? $lines : [], is_array(...)))),
    'discount'     => $value('discount'),
    'discountType' => $value('discount_type') ?: 'amount',
    'vat'          => $vat,
    'rate'         => (string) (float) $org->default_tax_rate,
    'prices'       => $prices,
    'currency'     => $org->currency,
];
?>
<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('documents.index') ?>">Documents</a></li>
    <li class="breadcrumb-item active"><?= $document === null ? 'New' : esc($document->number) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<form method="POST" action="<?= $document === null ? route('documents.store') : route('documents.update', $document) ?>" x-data="documentEditor(<?= esc(json_encode($state)) ?>)">
    <?= csrf_field() ?>
    <?php if ($document !== null): ?><input type="hidden" name="_method" value="PATCH"><?php endif ?>
    <input type="hidden" name="type" value="<?= esc($type) ?>">
    <?php if ($value('installment_id') !== ''): ?><input type="hidden" name="installment_id" value="<?= esc($value('installment_id')) ?>"><?php endif ?>

    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="f-client_id">Client <span class="text-danger">*</span></label>
                    <select id="f-client_id" name="client_id" class="form-select<?= invalid('client_id') ?>" required x-model="client" @change="project = ''">
                        <option value="">Choose …</option>
                        <option value="new">+ A new client</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?= esc($client['id']) ?>"<?= (string) $client['id'] === $value('client_id') ? ' selected' : '' ?>><?= esc($client['name']) ?></option>
                        <?php endforeach ?>
                    </select>
                    <?= error_feedback('client_id') ?>
                </div>
                <div class="col-md-6" x-show="projectsOfClient().length" x-cloak>
                    <label class="form-label" for="f-project_id">Project</label>
                    <select id="f-project_id" name="project_id" class="form-select<?= invalid('project_id') ?>" x-model="project">
                        <option value="">None</option>
                        <template x-for="choice in projectsOfClient()" :key="choice.id">
                            <option :value="choice.id" :selected="choice.id === project" x-text="choice.title"></option>
                        </template>
                    </select>
                    <?= error_feedback('project_id') ?>
                </div>
                <div class="col-12" x-show="client === 'new'" x-cloak>
                    <div class="border rounded p-3">
                        <div class="row g-3">
                            <?= field('text', 'client_name', 'Name of the new client', null, ['col' => 'col-md-4', 'attributes' => 'maxlength="255" :required="client === \'new\'"']) ?>
                            <?= field('tel', 'client_phone', 'Phone (WhatsApp)', null, ['col' => 'col-md-4', 'attributes' => 'maxlength="50"']) ?>
                            <?= field('email', 'client_email', 'Email', null, ['col' => 'col-md-4', 'attributes' => 'maxlength="255"']) ?>
                        </div>
                    </div>
                </div>
                <?= field('date', 'issue_date', 'Date', $values['issue_date'] ?? null, ['required' => true, 'col' => 'col-6 col-md-3']) ?>
                <?php if ($prices): ?>
                    <?= field('date', 'due_date', $type === 'quote' ? 'Valid until' : 'Pay by', $values['due_date'] ?? null, ['col' => 'col-6 col-md-3']) ?>
                <?php endif ?>
                <?php if (count($templates) > 1): ?>
                    <?= field('select', 'template_id', 'Design', $values['template_id'], ['options' => $templates, 'col' => 'col-md-6']) ?>
                <?php else: ?>
                    <input type="hidden" name="template_id" value="<?= esc($values['template_id']) ?>">
                <?php endif ?>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h6 class="mb-0"><?= $prices ? 'What do they pay for?' : 'What do you deliver?' ?></h6>
            <?php if ($type === 'invoice' || $type === 'quote'): ?>
                <div class="form-check form-switch mb-0 fw-normal small">
                    <input type="checkbox" class="form-check-input" id="show-costs" x-model="costs">
                    <label class="form-check-label" for="show-costs">Buying prices</label>
                </div>
            <?php endif ?>
        </div>
        <?php if (field_error('lines') !== null): ?><div class="alert alert-danger rounded-0 mb-0"><?= esc(field_error('lines')) ?></div><?php endif ?>
        <datalist id="item-names">
            <?php foreach ($items as $item): ?><option value="<?= esc($item['name']) ?>"><?php endforeach ?>
        </datalist>

        <template x-for="(line, i) in lines" :key="line.key">
            <div class="border-bottom p-3">
                <input type="hidden" :name="`lines[${i}][item_id]`" :value="line.item_id">
                <input type="hidden" :name="`lines[${i}][subscription_id]`" :value="line.subscription_id">
                <div class="row g-2">
                    <div class="<?= $prices ? 'col-12 col-lg-5' : 'col-7 col-lg-9' ?>">
                        <input type="text" class="form-control" list="item-names" maxlength="255" autocomplete="off" aria-label="What" placeholder="Product, service or work"
                               :name="`lines[${i}][name]`" x-model="line.name" @change="fill(line)">
                        <textarea class="form-control form-control-sm mt-1" rows="1" aria-label="Details" placeholder="Details (not needed)" :name="`lines[${i}][description]`"
                                  x-model="line.description" x-init="$nextTick(() => grow($el))" @input="grow($el)"></textarea>
                    </div>
                    <div class="<?= $prices ? 'col-3 col-lg-1' : 'col-3 col-lg-2' ?>">
                        <input type="number" class="form-control px-2 text-end" step="0.01" min="0.01" inputmode="decimal" aria-label="Quantity" placeholder="Qty" title="How many" :name="`lines[${i}][quantity]`" x-model="line.quantity">
                    </div>
                    <?php if ($prices): ?>
                        <div class="<?= $vat ? 'col-5 col-lg-2' : 'col-8 col-lg-3' ?>">
                            <input type="number" class="form-control text-end" step="0.01" inputmode="decimal" aria-label="Price for one" placeholder="Price for one" title="Price for one<?= $vat ? ', before VAT' : '' ?>" :name="`lines[${i}][unit_price]`" x-model="line.unit_price">
                            <div class="input-group input-group-sm mt-1" x-show="costs" x-cloak>
                                <span class="input-group-text" title="What one costs you: the client does not see this">Cost</span>
                                <input type="number" class="form-control text-end" step="0.01" min="0" inputmode="decimal" aria-label="What one costs you" :name="`lines[${i}][unit_cost]`" x-model="line.unit_cost">
                            </div>
                        </div>
                        <?php if ($vat): ?>
                            <div class="col-3 col-lg-1">
                                <input type="number" class="form-control px-2 text-end" step="0.01" min="0" max="100" inputmode="decimal" aria-label="VAT in percent" title="VAT in percent" :placeholder="rate + '%'" :name="`lines[${i}][tax_rate]`" x-model="line.tax_rate">
                            </div>
                        <?php endif ?>
                        <div class="col-10 col-lg-2 text-end align-self-center fw-semibold" x-text="show(total(line))"></div>
                    <?php endif ?>
                    <div class="col-2 col-lg-1 text-end">
                        <button type="button" class="btn btn-light btn-sm text-danger" aria-label="Remove this line" title="Remove this line" @click="remove(i)"><?= icon('trash', '') ?></button>
                    </div>
                </div>
            </div>
        </template>

        <div class="card-body">
            <button type="button" class="btn btn-outline-primary btn-sm" @click="add(true)"><?= icon('plus-lg') ?>Add a line</button>
        </div>

        <?php if ($prices): ?>
            <div class="card-footer">
                <div class="row justify-content-end">
                    <dl class="col-md-8 col-lg-6 row mb-0 text-end align-items-center">
                        <dt class="col-5 fw-normal text-muted">Discount</dt>
                        <dd class="col-7">
                            <div class="input-group input-group-sm">
                                <input type="number" name="discount" class="form-control text-end<?= invalid('discount') ?>" step="0.01" min="0" inputmode="decimal" aria-label="Discount" placeholder="0" x-model="discount">
                                <select name="discount_type" class="form-select" style="flex:0 0 5.5rem" aria-label="Discount as" x-model="discountType">
                                    <option value="amount"><?= esc($org->currency) ?></option>
                                    <option value="percent"<?= $state['discountType'] === 'percent' ? ' selected' : '' ?>>%</option>
                                </select>
                                <?= error_feedback('discount') ?>
                            </div>
                        </dd>
                        <?php if ($vat): ?>
                            <dt class="col-5 fw-normal text-muted">Before VAT</dt><dd class="col-7" x-text="show(sums().net)"></dd>
                            <dt class="col-5 fw-normal text-muted">VAT</dt><dd class="col-7" x-text="show(sums().tax)"></dd>
                        <?php endif ?>
                        <dt class="col-5 fs-5">Total</dt><dd class="col-7 fs-5 fw-semibold text-nowrap" x-text="currency + ' ' + show(sums().total)"></dd>
                        <dt class="col-7 fw-normal text-muted small" x-show="sums().cost > 0" x-cloak>Left for you (only you see this)</dt>
                        <dd class="col-5 small mb-0" :class="sums().net < sums().cost ? 'text-danger' : 'text-success'" x-show="sums().cost > 0" x-cloak x-text="show(sums().net - sums().cost)"></dd>
                    </dl>
                </div>
            </div>
        <?php endif ?>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <?= field('textarea', 'notes', $type === 'invoice' ? 'Note on the invoice' : 'Note to the client', $values['notes'] ?? null, ['col' => '', 'rows' => 2, 'placeholder' => $type === 'quote' ? 'e.g. what is included, and when you can start' : 'Not needed']) ?>
        </div>
    </div>

    <div class="d-flex gap-2 mb-4">
        <button type="submit" class="btn btn-primary">Save draft</button>
        <a href="<?= $document === null ? esc(back_url(route('documents.index'))) : route('documents.show', $document) ?>" class="btn btn-light">Back</a>
    </div>
    <noscript><div class="alert alert-warning">Writing documents needs JavaScript. Please switch it on in your browser.</div></noscript>
</form>
<?= $this->endSection() ?>
