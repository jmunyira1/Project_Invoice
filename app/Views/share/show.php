<?php /* What a client sees with the link to a document. It has no menu, and shows nothing internal. */ ?>
<?php $org = $document->organisation; $pdf = route('share.pdf', $document->share_token) ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= esc($document->type_label) ?> <?= esc($document->number) ?> — <?= esc($org->name) ?></title>
    <?= vite_tags() ?>
</head>
<body class="bg-body-tertiary">
<main class="container py-4" style="max-width:46rem">
    <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
        <?php if ($org->logo_path): ?>
            <img src="<?= upload_url($org->logo_path) ?>" alt="<?= esc($org->name) ?>" style="max-height:48px;max-width:180px">
        <?php else: ?>
            <span class="fs-5 fw-semibold"><?= esc($org->name) ?></span>
        <?php endif ?>
        <a href="<?= esc($pdf) ?>?download=1" class="btn btn-primary btn-sm"><?= icon('download') ?>Download PDF</a>
    </div>

    <?php if ($document->voided_at): ?>
        <div class="alert alert-secondary"><?= icon('x-circle', 'me-2') ?>This <?= esc(strtolower($document->type_label)) ?> was cancelled. Please ignore it.</div>
    <?php endif ?>

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <h1 class="h4 mb-1"><?= esc($document->document_title) ?> <?= esc($document->number) ?></h1>
                    <div class="text-muted">For <?= esc($document->client->name) ?></div>
                    <?php if ($document->project): ?><div class="text-muted small"><?= esc($document->project->title) ?></div><?php endif ?>
                </div>
                <div class="text-sm-end small">
                    <div><span class="text-muted">Date</span> <?= nice_date($document->issue_date) ?></div>
                    <?php if ($document->due_date): ?><div><span class="text-muted"><?= $document->type === 'quote' ? 'Valid until' : 'Pay by' ?></span> <?= nice_date($document->due_date) ?></div><?php endif ?>
                    <?php if ($document->etims_number): ?><div><span class="text-muted">KRA invoice</span> <?= $document->etims_link ? '<a href="' . esc($document->etims_link) . '" rel="noopener">' . esc($document->etims_number) . '</a>' : esc($document->etims_number) ?></div><?php endif ?>
                    <?php if ($document->type === 'invoice' && ! $document->voided_at): ?>
                        <span class="badge badge-soft-<?= $document->balance <= 0 ? 'success' : ($document->is_overdue ? 'danger' : 'warning') ?> mt-1"><?= $document->balance <= 0 ? 'Paid, thank you' : ($document->is_overdue ? 'Overdue' : 'To pay') ?></span>
                    <?php endif ?>
                </div>
            </div>
        </div>
        <?php if ($document->type === 'receipt'): ?>
            <div class="card-body border-top">
                <div class="text-muted">Received</div>
                <div class="fs-3 fw-semibold text-success"><?= money($document->amount, $org->currency) ?></div>
                <?php if ($document->payment): ?><div class="text-muted small"><?= nice_date($document->payment->paid_on) ?>, <?= esc($document->payment->method_label) ?><?= $document->payment->reference ? ', ' . esc($document->payment->reference) : '' ?></div><?php endif ?>
            </div>
        <?php else: ?>
            <div class="border-top"><?= view('documents/_lines', ['document' => $document], ['saveData' => false]) ?></div>
        <?php endif ?>
        <?php if ($document->notes): ?><div class="card-footer small"><?= nl2br(esc($document->notes)) ?></div><?php endif ?>
    </div>

    <?php if ($document->type === 'invoice' && ! $document->voided_at && $document->balance > 0 && $org->pay_to_accounts !== []): ?>
        <div class="card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">How to pay</h2></div>
            <div class="card-body d-flex flex-wrap gap-4">
                <?php foreach ($org->pay_to_accounts as $account): ?><div style="white-space:pre-line"><?= esc($account->pay_to) ?></div><?php endforeach ?>
            </div>
        </div>
    <?php endif ?>

    <p class="text-center text-muted small mb-0"><?= esc(implode(' · ', array_filter([$org->name, $org->phone, $org->email]))) ?></p>
</main>
</body>
</html>
