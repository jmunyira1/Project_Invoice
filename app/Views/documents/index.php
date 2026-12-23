<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Documents<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Documents</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $link = static fn (array $change): string => route('documents.index', array_filter($change + ['type' => $type, 'status' => $status, 'q' => $search], static fn ($v): bool => $v !== '')) ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <ul class="nav nav-pills small">
        <?php foreach (['' => 'All', 'invoice' => 'Invoices', 'quote' => 'Quotes', 'receipt' => 'Receipts', 'delivery_note' => 'Delivery notes'] as $value => $label): ?>
            <li class="nav-item"><a class="nav-link py-1 px-2 <?= $type === $value ? 'active' : '' ?>" href="<?= $link(['type' => $value, 'status' => '']) ?>"><?= $label ?></a></li>
        <?php endforeach ?>
    </ul>
    <?= view('documents/_new_menu', [], ['saveData' => false]) ?>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <form method="GET" class="d-flex flex-wrap gap-2">
            <?php if ($type !== ''): ?><input type="hidden" name="type" value="<?= esc($type) ?>"><?php endif ?>
            <select name="status" class="form-select form-select-sm w-auto" aria-label="Status" onchange="this.form.submit()">
                <option value="">Any status</option>
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= esc($value) ?>"<?= $value === $status ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
            <input type="search" name="q" class="form-control form-control-sm w-auto" value="<?= esc($search) ?>" placeholder="Number, client or project" aria-label="Search">
        </form>
        <?php if ($owed !== null): ?><span class="fw-semibold"><?= money($owed) ?> <span class="text-muted fw-normal">to be paid</span></span><?php endif ?>
    </div>
    <div class="card-body p-0">
        <?php if ($documents === []): ?>
            <?= view('partials/empty', [
                'icon'   => 'file-earmark-text',
                'text'   => $search !== '' || $status !== '' || $type !== '' ? 'Nothing found.' : 'No documents yet. Write your first invoice or quote.',
                'button' => '<a href="' . route('documents.create', ['type' => $type === '' || $type === 'receipt' ? 'invoice' : $type]) . '" class="btn btn-primary btn-sm">Write one</a>',
            ], ['saveData' => false]) ?>
        <?php else: ?>
            <?= view('documents/_table', ['documents' => $documents], ['saveData' => false]) ?>
            <?php if ($pager->getPageCount() > 1): ?>
                <div class="p-3 border-top"><?= $pager->links('default', 'bootstrap') ?></div>
            <?php endif ?>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>
