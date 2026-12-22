<?= $this->extend('layouts/guest') ?>

<?= $this->section('title') ?>Sign in<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="text-center mb-3">
    <h4 class="fw-semibold mb-1">Sign in</h4>
    <p class="text-muted small mb-0">Enter your email &amp; password to continue</p>
</div>

<?php /* Only on a demo deployment: APP_DEMO, APP_DEMO_EMAIL and APP_DEMO_PASSWORD */ ?>
<?php if (config('Site')->showsDemoLogin()): ?>
    <div class="alert alert-light border small py-2 mb-3">
        <div class="text-muted text-uppercase fw-semibold mb-1" style="font-size:.65rem;letter-spacing:.05em">
            Demo credentials
        </div>
        <div class="d-flex justify-content-between">
            <span><span class="badge badge-soft-danger me-1">Admin</span><code><?= esc(config('Site')->demoEmail) ?></code></span>
            <span><span class="badge badge-soft-danger me-1">Pass</span><code><?= esc(config('Site')->demoPassword) ?></code></span>
        </div>
    </div>
<?php endif ?>

<?= $this->include('auth/_messages') ?>

<form method="POST" action="<?= url_to('login') ?>">
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="email" class="form-label fw-medium">Email address</label>
        <input id="email" type="email" name="email" value="<?= esc(field_value('email')) ?>"
               class="form-control<?= invalid('email') ?>"
               placeholder="you@example.com" required autofocus autocomplete="username">
        <?= error_feedback('email') ?>
    </div>

    <div class="mb-3">
        <label for="password" class="form-label fw-medium">Password</label>
        <div class="input-group">
            <input id="password" type="password" name="password"
                   class="form-control<?= invalid('password') ?>"
                   placeholder="••••••••" required autocomplete="current-password">
            <button type="button" class="btn btn-outline-secondary" onclick="togglePwd(this)" aria-label="Show password">
                <i class="bi bi-eye"></i>
            </button>
            <?= error_feedback('password') ?>
        </div>
    </div>

    <div class="d-flex align-items-center justify-content-between mb-3">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="remember" name="remember">
            <label class="form-check-label small text-muted" for="remember">Remember me</label>
        </div>
        <a href="<?= url_to('magic-link') ?>" class="small text-decoration-none">Forgot password?</a>
    </div>

    <button type="submit" class="btn btn-primary w-100">Sign in</button>
</form>

<script>
    function togglePwd(btn) {
        const input = document.getElementById('password');
        const hidden = input.type === 'password';
        input.type = hidden ? 'text' : 'password';
        btn.querySelector('i').className = hidden ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
</script>
<?= $this->endSection() ?>
