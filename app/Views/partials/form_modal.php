<?php /* A form as a pop-up: see BaseController::form() */ ?>
<form method="POST" action="<?= esc($form['action']) ?>" hx-post="<?= esc($form['action']) ?>"
      hx-target="#app-modal-content" hx-swap="innerHTML" hx-disabled-elt="find button[type=submit]"
      <?php if ($form['files']): ?>enctype="multipart/form-data" hx-encoding="multipart/form-data"<?php endif ?>>
    <div class="modal-header">
        <h5 class="modal-title"><?= icon($form['icon'], 'me-2') ?><?= esc($form['title']) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>
    <div class="modal-body">
        <?= csrf_field() ?>
        <?php if ($form['method'] !== 'POST'): ?><input type="hidden" name="_method" value="<?= esc($form['method']) ?>"><?php endif ?>
        <?= $this->include($fields) ?>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= $form['danger'] ? 'Keep it' : 'Close' ?></button>
        <button type="submit" class="btn btn-<?= $form['danger'] ? 'danger' : 'primary' ?>">
            <span class="htmx-indicator spinner-border spinner-border-sm me-1"></span><?= esc($form['submit']) ?>
        </button>
    </div>
</form>
