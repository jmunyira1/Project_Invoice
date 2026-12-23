<?php /* What needs doing: $items, see App\Libraries\ToDo */ ?>
<?php foreach ($items as $item): ?>
    <a href="<?= esc($item->url) ?>" class="list-group-item list-group-item-action d-flex align-items-start gap-2 border-0"
       <?php if ($item->popup): ?>hx-get="<?= esc($item->url) ?>" hx-target="#app-modal-content"<?php endif ?>>
        <?= icon($item->icon, "text-{$item->level} mt-1") ?>
        <span class="flex-grow-1 text-wrap"><?= esc($item->text) ?></span>
        <?= icon('chevron-right', 'text-muted small mt-1') ?>
    </a>
<?php endforeach ?>
