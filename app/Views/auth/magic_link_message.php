<?= $this->extend('layouts/guest') ?>

<?= $this->section('title') ?>Check your email<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="text-center">
    <i class="bi bi-envelope-check fs-1 text-success"></i>
    <h4 class="fw-semibold mt-2 mb-1">Check your email</h4>
    <p class="text-muted small">
        We sent you a login link. It works once, for <?= esc((string) (setting('Auth.magicLinkLifetime') / MINUTE)) ?> minutes.
    </p>
    <a href="<?= url_to('login') ?>" class="small text-decoration-none">Back to sign in</a>
</div>
<?= $this->endSection() ?>
