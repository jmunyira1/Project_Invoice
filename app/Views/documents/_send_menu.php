<?php /* The ways to give a document to the client: $document */ ?>
<?php
$isDraft  = $document->is_draft;
$file     = \App\Libraries\DocumentPdf::fileName($document);
// "final": as it is once it is sent, without the draft mark.
$url      = route('documents.pdf', $isDraft ? [$document, 'final' => 1] : $document);
$sent     = $isDraft ? route('documents.markSent', $document) : '';
$first    = $isDraft || $document->type === 'receipt'; // a receipt is never a draft, and nobody records that it was sent
$reminder = ! $isDraft && $document->type === 'invoice' && $document->balance > 0;
?>
<div class="dropdown">
    <button type="button" class="btn btn-<?= $first ? 'primary' : 'outline-primary' ?> btn-sm dropdown-toggle" data-bs-toggle="dropdown" data-pdf-ahead="<?= esc($url) ?>"><?= icon('send') ?><?= $first ? 'Send' : 'Send again' ?></button>
    <div class="dropdown-menu dropdown-menu-end">
        <button type="button" class="dropdown-item" data-pdf="<?= esc($url) ?>" data-pdf-name="<?= esc($file) ?>" data-pdf-sent="<?= esc($sent) ?>" data-pdf-share
                data-pdf-title="<?= esc(\App\Libraries\DocumentMessage::subject($document)) ?>" hidden><?= icon('share', 'me-2') ?>Share the PDF (WhatsApp, email …)</button>
        <form method="POST" action="<?= route('documents.whatsapp', $document) ?>" target="_blank" data-reload-on-return>
            <?= csrf_field() ?>
            <button type="submit" class="dropdown-item"><?= icon('whatsapp', 'me-2') ?>WhatsApp message with a link</button>
            <?php if ($reminder): ?>
                <button type="submit" class="dropdown-item" name="reminder" value="1"><?= icon('bell', 'me-2') ?>WhatsApp reminder to pay</button>
            <?php endif ?>
        </form>
        <?= modal_link(route('documents.email', $document), 'Email with the PDF', 'dropdown-item', 'envelope') ?>
        <div class="dropdown-divider"></div>
        <a class="dropdown-item" href="<?= route('documents.pdf', [$document, 'download' => 1]) ?>" data-pdf="<?= esc($url) ?>" data-pdf-name="<?= esc($file) ?>" data-pdf-sent="<?= esc($sent) ?>"><?= icon('download', 'me-2') ?>Download the PDF</a>
        <?php if ($isDraft): ?>
            <?= post_button($sent, 'I gave it already, mark it as sent', 'dropdown-item', 'check2') ?>
        <?php endif ?>
    </div>
</div>
