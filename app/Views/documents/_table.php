<?php /* A table of documents: $documents, and maybe $without ('client' or 'project': a column that says nothing here) */ ?>
<?php $without ??= null ?>
<div class="table-responsive">
    <table class="table table-clean table-hover align-middle mb-0">
        <thead>
        <tr>
            <th>Document</th>
            <?php if ($without !== 'client'): ?><th class="d-none d-sm-table-cell">Client</th><?php endif ?>
            <th class="d-none d-md-table-cell">Date</th>
            <th class="d-none d-sm-table-cell">Status</th>
            <th class="text-end">Total</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($documents as $document): ?>
            <tr class="<?= $document->voided_at ? 'opacity-50' : '' ?>">
                <td>
                    <a href="<?= route('documents.show', $document) ?>" class="fw-semibold text-nowrap <?= $document->voided_at ? 'text-decoration-line-through' : '' ?>"><?= esc($document->number) ?></a>
                    <div class="text-muted small"><?= esc($document->type_label) ?><?= $without === 'project' || $document->project === null ? '' : ' · ' . esc($document->project->title) ?></div>
                    <?php if ($without !== 'client'): ?><div class="small d-sm-none"><?= esc($document->client->name) ?></div><?php endif ?>
                    <div class="text-muted small d-md-none"><?= nice_date($document->issue_date) ?></div>
                </td>
                <?php if ($without !== 'client'): ?>
                    <td class="d-none d-sm-table-cell"><a href="<?= route('clients.show', $document->client) ?>" class="text-body text-decoration-none"><?= esc($document->client->name) ?></a></td>
                <?php endif ?>
                <td class="text-muted small text-nowrap d-none d-md-table-cell">
                    <?= nice_date($document->issue_date) ?>
                    <?php if ($document->due_date && in_array($document->status_label, ['Unpaid', 'Part paid', 'Overdue', 'Waiting for answer', 'Expired'], true)): ?>
                        <div class="<?= $document->is_overdue ? 'text-danger' : '' ?>"><?= $document->type === 'quote' ? 'Valid until' : 'Due' ?> <?= nice_date($document->due_date) ?></div>
                    <?php endif ?>
                </td>
                <td class="d-none d-sm-table-cell"><span class="badge badge-soft-<?= esc($document->status_badge) ?>"><?= esc($document->status_label) ?></span></td>
                <td class="text-end text-nowrap">
                    <?php if ($document->type !== 'delivery_note'): ?>
                        <?= number_format($document->amount, 2) ?>
                        <?php if ($document->status_label === 'Part paid' || ($document->is_overdue && $document->total_paid > 0)): ?><div class="text-muted small"><?= number_format($document->balance, 2) ?> left</div><?php endif ?>
                    <?php endif ?>
                    <div class="d-sm-none"><span class="badge badge-soft-<?= esc($document->status_badge) ?>"><?= esc($document->status_label) ?></span></div>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
