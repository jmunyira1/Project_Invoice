<?php /* Income and expenses of each month, as columns and as a table: $months, see Figures::byMonth() */ ?>
<?php
$scale = new \App\Libraries\ChartScale(max(array_map(static fn (array $m): float => max($m['income'], $m['expenses']), $months)));
$steps = count($scale->ticks) - 1;
$empty = array_filter($months, static fn (array $m): bool => $m['income'] != 0 || $m['expenses'] != 0) === [];
$many  = count($months) > 12;
?>
<?php if ($empty): ?>
    <p class="text-muted mb-0">Nothing was received or paid in these months yet.</p>
<?php else: ?>
    <div class="chart-legend small text-muted">
        <span><i class="chart-swatch chart-income"></i>Income</span>
        <span><i class="chart-swatch chart-expenses"></i>Expenses</span>
    </div>
    <div class="chart-plot">
        <div class="chart-ticks" aria-hidden="true">
            <?php foreach (array_reverse($scale->ticks) as $tick): ?><span><?= esc($scale->label($tick)) ?></span><?php endforeach ?>
        </div>
        <div class="chart-area">
            <?php foreach (array_keys($scale->ticks) as $i): ?><div class="chart-line<?= $i === 0 ? ' chart-baseline' : '' ?>" style="bottom:<?= round($i / $steps * 100, 3) ?>%"></div><?php endforeach ?>
            <div class="chart-columns">
                <?php foreach ($months as $month => $sum): ?>
                    <?php
                    $first = \CodeIgniter\I18n\Time::parse("{$month}-01");
                    $tip   = '<div>' . esc($first->format('F Y')) . '</div>'
                        . '<div class="text-nowrap"><span class="chart-key chart-income"></span><strong>' . money($sum['income']) . '</strong> income</div>'
                        . '<div class="text-nowrap"><span class="chart-key chart-expenses"></span><strong>' . money($sum['expenses']) . '</strong> expenses</div>'
                        . '<div class="text-nowrap"><span class="chart-key"></span><strong>' . money($sum['income'] - $sum['expenses']) . '</strong> left</div>';
                    ?>
                    <div class="chart-month" tabindex="0" role="img"
                         aria-label="<?= esc($first->format('F Y')) ?>: income <?= money($sum['income']) ?>, expenses <?= money($sum['expenses']) ?>"
                         data-bs-toggle="tooltip" data-bs-html="true" data-bs-title="<?= esc($tip) ?>">
                        <span class="chart-bar chart-income<?= $sum['income'] > 0 ? '' : ' d-none' ?>" style="height:<?= $scale->height($sum['income']) ?>%"></span>
                        <span class="chart-bar chart-expenses<?= $sum['expenses'] > 0 ? '' : ' d-none' ?>" style="height:<?= $scale->height($sum['expenses']) ?>%"></span>
                        <span class="chart-label<?= $many && ((int) substr($month, 5)) % 3 !== 1 ? ' d-none' : '' ?>"><?= esc($first->format($many ? 'M y' : 'M')) ?></span>
                    </div>
                <?php endforeach ?>
            </div>
        </div>
    </div>
    <details class="small">
        <summary class="text-muted">Show the numbers</summary>
        <table class="table table-sm mb-0 mt-2">
            <thead><tr><th>Month</th><th class="text-end">Income</th><th class="text-end">Expenses</th><th class="text-end">Left</th></tr></thead>
            <tbody>
            <?php foreach ($months as $month => $sum): ?>
                <tr>
                    <td><?= esc(\CodeIgniter\I18n\Time::parse("{$month}-01")->format('M Y')) ?></td>
                    <td class="text-end"><?= number_format($sum['income'], 2) ?></td>
                    <td class="text-end"><?= number_format($sum['expenses'], 2) ?></td>
                    <td class="text-end"><?= number_format($sum['income'] - $sum['expenses'], 2) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </details>
<?php endif ?>
