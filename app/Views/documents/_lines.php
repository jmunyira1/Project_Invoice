<?php /* What is on a document, with its totals: $document */ ?>
<?php $prices = $document->type !== 'delivery_note' ?>
<div class="table-responsive">
    <table class="table table-clean align-middle mb-0">
        <thead>
        <tr>
            <th>What</th>
            <th class="text-end">Quantity</th>
            <?php if ($prices): ?>
                <th class="text-end d-none d-sm-table-cell">Price</th>
                <?php if ($document->has_tax): ?><th class="text-end d-none d-sm-table-cell">VAT</th><?php endif ?>
                <th class="text-end">Total</th>
            <?php endif ?>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($document->lines as $line): ?>
            <tr>
                <td>
                    <span class="fw-semibold"><?= esc($line->name) ?></span>
                    <?php if ($line->description): ?><div class="text-muted small"><?= nl2br(esc($line->description)) ?></div><?php endif ?>
                </td>
                <td class="text-end"><?= plain_number($line->quantity) ?></td>
                <?php if ($prices): ?>
                    <td class="text-end text-nowrap d-none d-sm-table-cell"><?= number_format($line->unit_price, 2) ?></td>
                    <?php if ($document->has_tax): ?><td class="text-end text-muted d-none d-sm-table-cell"><?= plain_number($line->tax_rate) ?>%</td><?php endif ?>
                    <td class="text-end text-nowrap"><?= number_format($line->total_price, 2) ?></td>
                <?php endif ?>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
<?php if ($prices): ?>
    <?php $currency = $document->organisation->currency ?>
    <dl class="row mb-0 px-3 py-2 text-end text-nowrap">
        <?php if ($document->has_tax): ?>
            <dt class="col-5 col-sm-7 fw-normal text-muted">Before VAT</dt><dd class="col-7 col-sm-5 mb-1"><?= money($document->subtotal, $currency) ?></dd>
            <?php foreach ($document->tax_breakdown as $tax): ?>
                <dt class="col-5 col-sm-7 fw-normal text-muted">VAT (<?= plain_number($tax['rate']) ?>%)</dt><dd class="col-7 col-sm-5 mb-1"><?= money($tax['tax'], $currency) ?></dd>
            <?php endforeach ?>
        <?php endif ?>
        <dt class="col-5 col-sm-7 fs-5">Total</dt><dd class="col-7 col-sm-5 fs-5 fw-semibold"><?= money($document->total, $currency) ?></dd>
        <?php if ($document->type === 'invoice' && $document->total_paid > 0): ?>
            <dt class="col-5 col-sm-7 fw-normal text-muted">Paid</dt><dd class="col-7 col-sm-5 mb-1"><?= money($document->total_paid, $currency) ?></dd>
            <dt class="col-5 col-sm-7">Still to pay</dt><dd class="col-7 col-sm-5 fw-semibold"><?= money($document->balance, $currency) ?></dd>
        <?php endif ?>
    </dl>
<?php endif ?>
