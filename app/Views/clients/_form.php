<?php /* Shared by create/edit pages and the create/edit modal */ ?>
<?php /* $client is the model on edit; null/undefined on create */ ?>
<?php $client ??= null; ?>

<div class="row g-3">

    <?php /* Name */ ?>
    <div class="col-12">
        <label class="form-label" for="name">
            Client Name <span class="text-danger">*</span>
        </label>
        <input type="text"
               id="name"
               name="name"
               class="form-control<?= invalid('name') ?>"
               value="<?= esc(field_value('name', $client?->name ?? '')) ?>"
               placeholder="e.g. Acme Corporation"
               required
               autofocus>
        <?= error_feedback('name') ?>
    </div>

    <?php /* Email */ ?>
    <div class="col-md-6">
        <label class="form-label" for="email">Email Address</label>
        <input type="email"
               id="email"
               name="email"
               class="form-control<?= invalid('email') ?>"
               value="<?= esc(field_value('email', $client?->email ?? '')) ?>"
               placeholder="client@example.com">
        <?= error_feedback('email') ?>
    </div>

    <?php /* Phone */ ?>
    <div class="col-md-6">
        <label class="form-label" for="phone">Phone Number</label>
        <input type="text"
               id="phone"
               name="phone"
               class="form-control<?= invalid('phone') ?>"
               value="<?= esc(field_value('phone', $client?->phone ?? '')) ?>"
               placeholder="+254 7XX XXX XXX">
        <?= error_feedback('phone') ?>
    </div>

    <?php /* KRA PIN */ ?>
    <div class="col-md-6">
        <label class="form-label" for="kra_pin">
            KRA PIN
            <i class="bi bi-info-circle text-muted" data-bs-toggle="tooltip"
               title="Buyer's KRA PIN — required on tax invoices for VAT-registered clients."></i>
        </label>
        <input type="text"
               id="kra_pin"
               name="kra_pin"
               class="form-control text-uppercase<?= invalid('kra_pin') ?>"
               value="<?= esc(field_value('kra_pin', $client?->kra_pin ?? '')) ?>"
               placeholder="e.g. P051234567X">
        <?= error_feedback('kra_pin') ?>
    </div>

    <?php /* Address */ ?>
    <div class="col-12">
        <label class="form-label" for="address">Address</label>
        <textarea id="address"
                  name="address"
                  class="form-control<?= invalid('address') ?>"
                  rows="3"
                  placeholder="Street, City, Country"><?= esc(field_value('address', $client?->address ?? '')) ?></textarea>
        <?= error_feedback('address') ?>
    </div>

</div>
