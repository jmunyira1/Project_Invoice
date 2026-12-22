<?= $this->extend('layouts/guest') ?>

<?= $this->section('title') ?>Create account<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="text-center mb-3">
    <h4 class="fw-semibold mb-1">Create account</h4>
    <p class="text-muted small mb-0">Get started with your workspace</p>
</div>

<?= $this->include('auth/_messages') ?>

<form method="POST" action="<?= url_to('register') ?>">
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="name" class="form-label">Name</label>
        <input id="name" type="text" name="name" value="<?= esc(field_value('name')) ?>"
               class="form-control<?= invalid('name') ?>" required autofocus autocomplete="name">
        <?= error_feedback('name') ?>
    </div>

    <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input id="email" type="email" name="email" value="<?= esc(field_value('email')) ?>"
               class="form-control<?= invalid('email') ?>" required autocomplete="username">
        <?= error_feedback('email') ?>
    </div>

    <div class="mb-3">
        <label for="password" class="form-label">Password</label>
        <input id="password" type="password" name="password"
               class="form-control<?= invalid('password') ?>" required autocomplete="new-password">
        <?= error_feedback('password') ?>
    </div>

    <div class="mb-3">
        <label for="password_confirm" class="form-label">Confirm password</label>
        <input id="password_confirm" type="password" name="password_confirm"
               class="form-control<?= invalid('password_confirm') ?>" required autocomplete="new-password">
        <?= error_feedback('password_confirm') ?>
    </div>

    <button type="submit" class="btn btn-primary w-100">Register</button>

    <p class="text-center small text-muted mt-3 mb-0">
        Already registered?
        <a href="<?= url_to('login') ?>" class="text-decoration-none">Sign in</a>
    </p>
</form>
<?= $this->endSection() ?>
