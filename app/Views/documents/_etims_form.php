<p class="text-muted small">Make the invoice in eTIMS too (eCitizen, *222# or the eTIMS app), and write here the number that KRA gave it. It is then printed on your invoice.</p>
<div class="row g-3">
    <?= field('text', 'etims_number', 'KRA (eTIMS) invoice number', $document->etims_number, ['attributes' => 'maxlength="100"', 'col' => 'col-12']) ?>
    <?= field('text', 'etims_link', 'Link in its QR code', $document->etims_link, ['attributes' => 'maxlength="500" inputmode="url"', 'col' => 'col-12', 'placeholder' => 'https://', 'hint' => 'Not needed. With it, your invoice gets the QR code too, so that your client can check it at KRA.']) ?>
</div>
