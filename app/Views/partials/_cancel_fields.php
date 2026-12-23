<p><?= esc($explanation) ?></p>
<p class="text-muted small">It stays in the history, marked as cancelled, so that your records are complete.</p>
<div class="row g-3">
    <?= field('text', 'reason', 'Why?', null, ['required' => true, 'col' => 'col-12', 'placeholder' => 'For example: entered twice, wrong amount', 'attributes' => 'maxlength="255" autofocus']) ?>
</div>
