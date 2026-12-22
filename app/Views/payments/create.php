<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Record Payment<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('payments.index') ?>">Payments</a></li>
    <li class="breadcrumb-item active">Record Payment</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row justify-content-center">
    <div class="col-xl-7 col-lg-9">
        <div class="card">
            <div class="card-header pb-0"><h5>Record Payment</h5></div>
            <div class="card-body">
                <form method="POST" action="<?= route('payments.store') ?>">
                    <?= csrf_field() ?>
                    <div class="row g-3">

                        <?php /* Project */ ?>
                        <div class="col-12">
                            <label class="form-label">Project <span class="text-danger">*</span></label>
                            <select name="project_id"
                                    class="form-select<?= invalid('project_id') ?>"
                                    id="projectSelect"
                                    required>
                                <option value="">— Select project —</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?= esc($project->id) ?>"
                                        <?= field_value('project_id', $selectedProjectId) == $project->id ? 'selected' : '' ?>>
                                        <?= esc($project->title) ?> (<?= esc($project->client->name) ?>)
                                    </option>
                                <?php endforeach ?>
                            </select>
                            <?= error_feedback('project_id') ?>
                        </div>

                        <?php /* Link to document (optional) */ ?>
                        <?php if ($documents !== []): ?>
                            <div class="col-12">
                                <label class="form-label">Link to Document (optional)</label>
                                <select name="document_id"
                                        class="form-select<?= invalid('document_id') ?>">
                                    <option value="">— No specific document —</option>
                                    <?php foreach ($documents as $doc): ?>
                                        <option value="<?= esc($doc->id) ?>"
                                            <?= field_value('document_id', service('request')->getGet('document_id')) == $doc->id ? 'selected' : '' ?>>
                                            <?= esc($doc->number) ?> — <?= esc($doc->type_label) ?>
                                            (<?= esc($currency) ?> <?= number_format($doc->balance, 2) ?> outstanding)
                                        </option>
                                    <?php endforeach ?>
                                </select>
                                <?= error_feedback('document_id') ?>
                            </div>
                        <?php else: ?>
                            <input type="hidden" name="document_id"
                                   value="<?= esc(field_value('document_id', service('request')->getGet('document_id'))) ?>">
                        <?php endif ?>

                        <?php /* Payment type (kind) */ ?>
                        <div class="col-md-6">
                            <label class="form-label">Payment Type <span class="text-danger">*</span></label>
                            <select name="kind" class="form-select<?= invalid('kind') ?>" required>
                                <?php foreach (\App\Entities\Payment::KINDS as $val => $label): ?>
                                    <option value="<?= esc($val) ?>" <?= field_value('kind', 'part_payment') === $val ? 'selected' : '' ?>>
                                        <?= esc($label) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                            <?= error_feedback('kind') ?>
                        </div>

                        <?php /* Settle installment (optional) */ ?>
                        <?php if ($installments !== []): ?>
                            <div class="col-md-6">
                                <label class="form-label">Settle Installment (optional)</label>
                                <select name="installment_id" class="form-select<?= invalid('installment_id') ?>">
                                    <option value="">— None —</option>
                                    <?php foreach ($installments as $inst): ?>
                                        <option value="<?= esc($inst->id) ?>" <?= field_value('installment_id') == $inst->id ? 'selected' : '' ?>>
                                            <?= esc($inst->label) ?> (<?= esc($currency) ?> <?= number_format($inst->balance, 2) ?> left)
                                        </option>
                                    <?php endforeach ?>
                                </select>
                                <?= error_feedback('installment_id') ?>
                            </div>
                        <?php endif ?>

                        <?php /* Amount */ ?>
                        <div class="col-md-6">
                            <label class="form-label">
                                Amount (<?= esc($currency) ?>) <span class="text-danger">*</span>
                            </label>
                            <input type="number"
                                   name="amount"
                                   class="form-control<?= invalid('amount') ?>"
                                   value="<?= esc(field_value('amount')) ?>"
                                   min="0.01" step="0.01"
                                   placeholder="0.00"
                                   required>
                            <?= error_feedback('amount') ?>
                        </div>

                        <?php /* Payment date */ ?>
                        <div class="col-md-6">
                            <label class="form-label">Payment Date <span class="text-danger">*</span></label>
                            <input type="date"
                                   name="paid_on"
                                   class="form-control<?= invalid('paid_on') ?>"
                                   value="<?= esc(field_value('paid_on', date('Y-m-d'))) ?>"
                                   required>
                            <?= error_feedback('paid_on') ?>
                        </div>

                        <?php /* Method */ ?>
                        <div class="col-md-6">
                            <label class="form-label">Payment Method <span class="text-danger">*</span></label>
                            <select name="method"
                                    class="form-select<?= invalid('method') ?>"
                                    id="methodSelect"
                                    required>
                                <option value="">— Select method —</option>
                                <?php foreach (\App\Entities\Payment::METHODS as $val => $label): ?>
                                    <option value="<?= esc($val) ?>"
                                        <?= field_value('method') === $val ? 'selected' : '' ?>>
                                        <?= esc($label) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                            <?= error_feedback('method') ?>
                        </div>

                        <?php /* Reference */ ?>
                        <div class="col-md-6">
                            <label class="form-label" id="refLabel">
                                Reference
                            </label>
                            <input type="text"
                                   name="reference"
                                   id="referenceInput"
                                   class="form-control<?= invalid('reference') ?>"
                                   value="<?= esc(field_value('reference')) ?>"
                                   placeholder="e.g. M-Pesa code, cheque number">
                            <?= error_feedback('reference') ?>
                        </div>

                        <?php /* Notes */ ?>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes"
                                      class="form-control<?= invalid('notes') ?>"
                                      rows="2"
                                      placeholder="Any additional notes..."><?= esc(field_value('notes')) ?></textarea>
                            <?= error_feedback('notes') ?>
                        </div>

                    </div>

                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="generate_receipt" value="1"
                               id="genReceipt" <?= field_value('generate_receipt') ? 'checked' : '' ?>>
                        <label class="form-check-label" for="genReceipt">
                            Generate a receipt document for this payment
                        </label>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-success">Save Payment</button>
                        <a href="<?= route('payments.index') ?>" class="btn btn-light">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // Update the reference label based on payment method
    document.getElementById('methodSelect')?.addEventListener('change', function () {
        const labels = {
            mpesa: 'M-Pesa Transaction Code',
            cheque: 'Cheque Number',
            bank: 'Transaction Reference',
            card: 'Transaction Reference',
            cash: 'Reference (optional)',
        };
        document.getElementById('refLabel').textContent = labels[this.value] || 'Reference';
    });
</script>
<?= $this->endSection() ?>
