<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <title><?= esc(app_name()) ?> — <?= $this->renderSection('title') ?></title>

    <script>
        // Light or dark, before anything is drawn: the saved choice, or else the OS setting.
        document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('theme')
            || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <?= vite_tags() ?>

</head>
<body class="login-page bg-body-secondary">
<div class="login-box">
    <div class="login-logo mb-2">
        <a href="<?= base_url() ?>" class="text-decoration-none">
            <i class="bi bi-receipt-cutoff me-1"></i>
            <b><?= esc(app_name()) ?></b>
        </a>
    </div>
    <div class="card shadow-sm">
        <div class="card-body login-card-body">
            <?= $this->renderSection('content') ?>
        </div>
    </div>
</div>
</body>
</html>
