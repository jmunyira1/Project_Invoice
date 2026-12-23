<?php /* A figure on the dashboard: $label, $value (HTML), $note (HTML), $url */ ?>
<div class="col-6 col-xl-3">
    <a href="<?= esc($url) ?>" class="card stat-tile h-100 mb-0 text-body text-decoration-none">
        <div class="card-body p-3">
            <div class="text-muted small"><?= esc($label) ?></div>
            <div class="stat-value"><?= $value ?></div>
            <div class="text-muted small"><?= $note ?></div>
        </div>
    </a>
</div>
