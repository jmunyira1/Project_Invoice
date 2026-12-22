<?= $this->extend('layouts/guest') ?>

<?= $this->section('title') ?>Forgot password<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="text-center mb-3">
    <h4 class="fw-semibold mb-1">Forgot password?</h4>
    <p class="text-muted small mb-0">Enter your email and we'll send you a link that logs you in, so you can set a new password.</p>
</div>

<?= $this->include('auth/_messages') ?>

<form method="POST" action="<?= url_to('magic-link') ?>">
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="email" class="form-label">Email address</label>
        <input id="email" type="email" name="email" value="<?= esc(field_value('email')) ?>"
               class="form-control<?= invalid('email') ?>"
               placeholder="you@example.com" required autofocus autocomplete="username">
        <?= error_feedback('email') ?>
    </div>

    <button type="submit" class="btn btn-primary w-100">Send login link</button>

    <p class="text-center small mt-3 mb-0">
        <a href="<?= url_to('login') ?>" class="text-decoration-none">Back to sign in</a>
    </p>
</form>
<?= $this->endSection() ?>
