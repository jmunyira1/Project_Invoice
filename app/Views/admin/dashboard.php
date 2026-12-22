<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Admin Panel<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Admin Panel</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="card">
    <div class="card-body text-center text-muted py-5">
        <i class="bi bi-shield-lock fs-1 d-block mb-2" style="opacity:.3"></i>
        There are no admin tools yet.
    </div>
</div>
<?= $this->endSection() ?>
