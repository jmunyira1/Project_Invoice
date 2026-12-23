<?php $log = config('Email')->protocol === 'log' ?>
<?php if ($log): ?>
    <div class="alert alert-warning py-2">This server is not set up to send email yet. What you send here is only written to its log. Share the PDF from the Send menu instead.</div>
<?php endif ?>
<?php if ($document->is_draft): ?>
    <p class="text-muted small">Sending it makes it final: it can no longer be changed.</p>
<?php endif ?>
<input type="hidden" name="reminder" value="<?= $reminder ? 1 : 0 ?>">
<div class="row g-3">
    <?= field('text', 'to', 'To', $document->client->email, ['required' => true, 'col' => 'col-12', 'placeholder' => 'client@example.com', 'attributes' => 'inputmode="email" autocapitalize="off"', 'hint' => 'More than one address? Put commas between them.']) ?>
    <?= field('text', 'subject', 'Subject', \App\Libraries\DocumentMessage::subject($document, $reminder), ['required' => true, 'col' => 'col-12']) ?>
    <?= field('textarea', 'message', 'Message', \App\Libraries\DocumentMessage::text($document, $reminder, attached: true), ['required' => true, 'col' => 'col-12', 'rows' => 12]) ?>
</div>
<p class="form-text mb-0"><?= icon('paperclip') ?><?= esc(\App\Libraries\DocumentPdf::fileName($document)) ?> is attached. Answers go to <?= esc(current_org()->email ?: 'the address that the server sends from') ?>.</p>
