<?php /* The button to write a new document: $query (client_id) */ ?>
<div class="btn-group">
    <a href="<?= route('documents.create', ['type' => 'invoice'] + ($query ?? [])) ?>" class="btn btn-primary btn-sm"><?= icon('plus-lg') ?>New invoice</a>
    <button type="button" class="btn btn-primary btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-label="Another kind of document"></button>
    <div class="dropdown-menu dropdown-menu-end">
        <a class="dropdown-item" href="<?= route('documents.create', ['type' => 'quote'] + ($query ?? [])) ?>"><?= icon('file-text', 'me-2') ?>New quote</a>
        <a class="dropdown-item" href="<?= route('documents.create', ['type' => 'delivery_note'] + ($query ?? [])) ?>"><?= icon('truck', 'me-2') ?>New delivery note</a>
    </div>
</div>
