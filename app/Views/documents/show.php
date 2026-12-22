<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($document->number) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('documents.index') ?>">Documents</a></li>
    <li class="breadcrumb-item active"><?= esc($document->number) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php /* Action bar */ ?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <div class="d-flex align-items-center gap-2">
        <i data-feather="<?= esc($document->type_icon) ?>" style="width:18px;height:18px" class="text-muted"></i>
        <h5 class="mb-0"><?= esc($document->type_label) ?>: <?= esc($document->number) ?></h5>
        <span class="badge badge-light-<?= esc($document->status_badge) ?>">
            <?= esc($document->status_label) ?>
        </span>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (!$document->sent_at): ?>
            <form method="POST" action="<?= route('documents.markSent', $document) ?>">
                <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i data-feather="send" style="width:13px;height:13px" class="me-1"></i>
                    Mark as Sent
                </button>
            </form>
        <?php endif ?>
        <a href="<?= route('documents.pdf', $document) ?>"
           target="_blank"
           class="btn btn-light btn-sm">
            <i data-feather="external-link" style="width:13px;height:13px" class="me-1"></i>
            Open in new tab
        </a>
        <a href="<?= route('documents.pdf', $document) ?>?download=1"
           class="btn btn-primary btn-sm">
            <i data-feather="download" style="width:13px;height:13px" class="me-1"></i>
            Download
        </a>
        <a href="<?= route('projects.show', $document->project) ?>"
           class="btn btn-light btn-sm">
            <i data-feather="arrow-left" style="width:13px;height:13px" class="me-1"></i>
            Back to Project
        </a>
        <form method="POST"
              action="<?= route('documents.destroy', $document) ?>"
              onsubmit="return confirm('Delete this document?')">
            <?= csrf_field() ?> <input type="hidden" name="_method" value="DELETE">
            <button type="submit" class="btn btn-light btn-sm text-danger">
                <i data-feather="trash-2" style="width:13px;height:13px"></i>
            </button>
        </form>
    </div>
</div>

<?php /* PDF embed */ ?>
<div class="card p-0" style="overflow:hidden">
    <iframe src="<?= route('documents.pdf', $document) ?>"
            style="width:100%; height:82vh; border:none; display:block;"
            title="<?= esc($document->type_label) ?> <?= esc($document->number) ?>">
        <p class="p-3 text-muted">
            Your browser cannot display the PDF inline.
            <a href="<?= route('documents.pdf', $document) ?>" target="_blank">Click here to open it.</a>
        </p>
    </iframe>
</div>
<?= $this->endSection() ?>
