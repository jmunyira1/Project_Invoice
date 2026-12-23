<?php /* Quotes, invoices, delivery notes and receipts */ ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0"><i class="bi bi-file-earmark-text me-2"></i>Documents</h6>
        <?= modal_link(route('projects.documents.choose', $project), 'New', 'btn btn-primary btn-sm', 'plus-lg') ?>
    </div>
    <div class="card-body p-0">
        <?php if ($project->documents === []): ?>
            <p class="text-muted text-center py-4 mb-0 small">No documents yet.</p>
        <?php else: ?>
            <?php foreach ($project->documents as $document) { $document->setRelation('project', null)->setRelation('client', $project->client); } ?>
            <?= view('documents/_table', ['documents' => $project->documents, 'without' => 'client'], ['saveData' => false]) ?>
        <?php endif ?>
    </div>
</div>
