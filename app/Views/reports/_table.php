<?php /* A ReportTable as HTML: $table */ ?>
<?php
$shown = static fn (mixed $value, string $type): string => match (true) {
    $value === null || $value === '' => '',
    $type === 'money'                => number_format((float) $value, 2),
    $type === 'number'               => plain_number($value),
    $type === 'percent'              => plain_number(round((float) $value * 100, 1)) . '%',
    $type === 'date'                 => nice_date($value),
    default                          => esc((string) $value),
};
$align = static fn (string $type): string => in_array($type, ['money', 'number', 'percent'], true) ? 'text-end text-nowrap' : ($type === 'date' ? 'text-nowrap' : '');
?>
<?php if ($table->rows === []): ?>
    <p class="text-muted text-center py-4 mb-0">Nothing here.</p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-clean align-middle mb-0 table-figures">
            <thead>
            <tr>
                <?php foreach ($table->columns as $label => $type): ?><th class="<?= $align($type) ?>"><?= esc((string) $label) ?></th><?php endforeach ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($table->rows as $row): ?>
                <?php if ($row->kind === 'heading'): ?>
                    <tr><th colspan="<?= count($table->columns) ?>" class="pt-4"><?= esc($row->cells[0]) ?></th></tr>
                    <?php continue ?>
                <?php endif ?>
                <tr class="<?= match ($row->kind) { 'total' => 'fw-semibold', 'strong' => 'fw-bold fs-5 table-active', default => '' } ?>">
                    <?php $types = $table->types($row) ?>
                    <?php foreach ($row->cells as $i => $value): ?>
                        <td class="<?= $align($types[$i]) ?>">
                            <?php if ($i === $row->linked && $row->url !== null): ?><a href="<?= esc($row->url) ?>"><?= $shown($value, $types[$i]) ?></a><?php else: ?><?= $shown($value, $types[$i]) ?><?php endif ?>
                        </td>
                    <?php endforeach ?>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
<?php endif ?>
