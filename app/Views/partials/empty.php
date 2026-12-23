<?php /* What a list shows when there is nothing in it: $icon, $text, and maybe $button (HTML) */ ?>
<div class="text-center text-muted py-5 px-3">
    <?= icon($icon, 'd-block fs-1 mb-2 opacity-25') ?>
    <p class="mb-3"><?= esc($text) ?></p>
    <?= $button ?? '' ?>
</div>
