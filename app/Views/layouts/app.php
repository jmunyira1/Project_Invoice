<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <title><?= $this->renderSection('title', true) ?> — <?= esc(org_name()) ?></title>

    <script>
        // Light or dark, before anything is drawn: the saved choice, or else the OS setting.
        document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('theme')
            || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <?= vite_tags() ?>
</head>

<?php
$user  = auth()->user();
$org   = current_org();
$owner = $user->isOwner();
$todo ??= $org === null ? [] : \App\Libraries\ToDo::items($org, $owner); // the dashboard has it already

// Heading => [route, active on, icon, text], ...
$menu = [
    'GENERAL' => [['dashboard', 'dashboard', 'house-door', 'Dashboard']],
    'SALES'   => [
        ['clients.index', 'clients.*', 'people', 'Clients'],
        ['projects.index', 'projects.*', 'kanban', 'Projects'],
        ['documents.index', 'documents.*', 'file-earmark-text', 'Documents'],
        ['subscriptions.index', 'subscriptions.*', 'arrow-repeat', 'Repeat services'],
        ['items.index', 'items.*', 'box-seam', 'Products & services'],
    ],
    'MONEY' => [
        ['payments.index', 'payments.*', 'cash-coin', 'Payments'],
        ['expenses.index', '*expense*', 'receipt', 'Expenses'],
        ['suppliers.index', 'suppliers.*', 'truck', 'Suppliers'],
        ...($owner ? [
            ['accounts.index', 'accounts.*', 'wallet2', 'Accounts'],
            ['reports.index', 'reports.*', 'graph-up-arrow', 'Reports'],
        ] : []),
    ],
    ...($owner ? ['SETTINGS' => [
        ['templates.index', 'templates.*', 'layout-text-window-reverse', 'Templates'],
        ['settings.index', 'settings.*', 'gear', 'Organisation'],
    ]] : []),
    ...($user->isSuperAdmin() ? ['SUPER ADMIN' => [['admin.dashboard', 'admin.*', 'shield-lock', 'Admin Panel']]] : []),
];
?>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div id="htmx-progress"></div>

<div class="app-wrapper">

    <?php /* ── Header / Navbar ─────────────────────────────────────────── */ ?>
    <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">

            <ul class="navbar-nav align-items-center">
                <li class="nav-item">
                    <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button">
                        <i class="bi bi-list fs-4 lh-1 d-block"></i>
                    </a>
                </li>
                <li class="nav-item d-none d-md-block">
                    <span class="navbar-text"><?= esc(org_name()) ?></span>
                </li>
            </ul>

            <ul class="navbar-nav ms-auto align-items-center">

                <?php /* Record something new, from any page */ ?>
                <li class="nav-item dropdown me-1">
                    <button type="button" class="btn btn-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown"><?= icon('plus-lg') ?>New</button>
                    <div class="dropdown-menu dropdown-menu-end shadow">
                        <a class="dropdown-item" href="<?= route('documents.create', ['type' => 'invoice']) ?>"><?= icon('file-earmark-text', 'me-2') ?>Invoice</a>
                        <a class="dropdown-item" href="<?= route('documents.create', ['type' => 'quote']) ?>"><?= icon('file-text', 'me-2') ?>Quote</a>
                        <?= modal_link(route('payments.create'), 'Payment from a client', 'dropdown-item', 'cash-coin') ?>
                        <?= modal_link(route('expenses.create'), 'Expense', 'dropdown-item', 'receipt') ?>
                        <?php if ($owner): ?><?= modal_link(route('moves.create', ['direction' => 'both']), 'Move between accounts', 'dropdown-item', 'arrow-left-right') ?><?php endif ?>
                        <div class="dropdown-divider"></div>
                        <?= modal_link(route('clients.create'), 'Client', 'dropdown-item', 'person-plus') ?>
                        <?= modal_link(route('projects.create'), 'Project', 'dropdown-item', 'kanban') ?>
                    </div>
                </li>

                <?php /* Dark mode toggle */ ?>
                <li class="nav-item">
                    <a class="nav-link" href="#" role="button" id="theme-toggle" title="Toggle theme">
                        <i class="bi bi-moon-stars"></i>
                    </a>
                </li>

                <?php /* Fullscreen */ ?>
                <li class="nav-item d-none d-sm-block">
                    <a class="nav-link" href="#" data-lte-toggle="fullscreen" role="button" title="Fullscreen">
                        <i class="bi bi-arrows-fullscreen"></i>
                    </a>
                </li>

                <?php /* What needs doing */ ?>
                <li class="nav-item dropdown">
                    <a class="nav-link position-relative" data-bs-toggle="dropdown" href="#" role="button" aria-label="What needs doing: <?= count($todo) ?>">
                        <i class="bi bi-bell"></i>
                        <?php if ($todo !== []): ?><span class="navbar-badge badge text-bg-danger"><?= count($todo) ?></span><?php endif ?>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow todo-menu">
                        <span class="dropdown-header">What needs doing</span>
                        <div class="dropdown-divider"></div>
                        <?php if ($todo === []): ?>
                            <p class="text-center text-muted small py-3 mb-0">Nothing is waiting for you.</p>
                        <?php else: ?>
                            <div class="list-group list-group-flush small"><?= view('partials/todo', ['items' => $todo], ['saveData' => false]) ?></div>
                        <?php endif ?>
                    </div>
                </li>

                <?php /* Profile */ ?>
                <li class="nav-item dropdown">
                    <a class="nav-link d-flex align-items-center gap-2" data-bs-toggle="dropdown" href="#" role="button">
                        <span class="avatar-circle" style="width:36px;height:36px;font-size:.8rem">
                            <?= esc($user->initials) ?>
                        </span>
                        <span class="d-none d-lg-flex flex-column lh-1 text-start">
                            <span class="fw-semibold small"><?= esc($user->name) ?></span>
                            <span class="text-muted text-capitalize" style="font-size:.72rem">
                                <?= esc($user->role) ?>
                            </span>
                        </span>
                        <i class="bi bi-chevron-down small d-none d-lg-inline"></i>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow">
                        <span class="dropdown-header text-truncate"><?= esc($user->email) ?></span>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="<?= route('profile.edit') ?>">
                            <i class="bi bi-person me-2"></i>Profile
                        </a>
                        <?php if ($owner): ?>
                            <a class="dropdown-item" href="<?= route('settings.index') ?>">
                                <i class="bi bi-gear me-2"></i>Settings
                            </a>
                        <?php endif ?>
                        <div class="dropdown-divider"></div>
                        <form method="POST" action="<?= route('logout') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="dropdown-item text-danger">
                                <i class="bi bi-box-arrow-right me-2"></i>Log Out
                            </button>
                        </form>
                    </div>
                </li>

            </ul>
        </div>
    </nav>

    <?php /* ── Sidebar ─────────────────────────────────────────────────── */ ?>
    <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
        <div class="sidebar-brand">
            <a href="<?= route('dashboard') ?>" class="brand-link d-flex align-items-center">
                <?php if ($org?->logo_path): ?>
                    <img src="<?= upload_url($org->logo_path) ?>" alt="logo"
                         class="brand-image opacity-75 shadow-sm rounded" style="max-height:33px">
                <?php else: ?>
                    <i class="bi bi-receipt-cutoff brand-image fs-4 ms-2 me-1"></i>
                <?php endif ?>
                <span class="brand-text fw-semibold text-truncate">
                    <?= esc(org_name()) ?>
                </span>
            </a>
        </div>

        <div class="sidebar-wrapper">
            <nav class="mt-2">
                <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">
                    <?php foreach ($menu as $heading => $links): ?>
                        <li class="nav-header"><?= esc($heading) ?></li>
                        <?php foreach ($links as [$name, $active, $icon, $text]): ?>
                            <li class="nav-item">
                                <a href="<?= route($name) ?>" class="nav-link <?= route_is($active) ? 'active' : '' ?>">
                                    <?= icon($icon, 'nav-icon') ?>
                                    <p><?= esc($text) ?></p>
                                </a>
                            </li>
                        <?php endforeach ?>
                    <?php endforeach ?>
                </ul>
            </nav>
        </div>
    </aside>

    <?php /* ── Main ────────────────────────────────────────────────────── */ ?>
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">
                <div class="row align-items-center">
                    <div class="col-sm-6">
                        <h3 class="mb-0"><?= $this->renderSection('title') ?></h3>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end mb-0">
                            <li class="breadcrumb-item">
                                <a href="<?= route('dashboard') ?>"><i class="bi bi-house-door"></i></a>
                            </li>
                            <?= $this->renderSection('breadcrumb') ?>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <?php /* Flash + validation */ ?>
                <div id="flash-holder">
                    <?php if (session('success')): ?>
                        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                            <i class="bi bi-check-circle me-2"></i><?= esc(session('success')) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif ?>
                    <?php if (session('error')): ?>
                        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                            <i class="bi bi-exclamation-circle me-2"></i><?= esc(session('error')) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif ?>
                    <?php if (validation_errors() !== []): ?>
                        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                            <i class="bi bi-exclamation-triangle me-2"></i>
                            <strong>Please fix the following:</strong>
                            <ul class="mb-0 mt-1">
                                <?php foreach (validation_errors() as $error): ?>
                                    <li><?= esc($error) ?></li>
                                <?php endforeach ?>
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif ?>
                </div>

                <?= $this->renderSection('content') ?>
            </div>
        </div>
    </main>

    <?php /* ── Footer ──────────────────────────────────────────────────── */ ?>
    <footer class="app-footer">
        <div class="float-end d-none d-sm-inline">Invoicing &amp; Projects</div>
        <strong>&copy; <?= date('Y') ?> <?= esc(org_name()) ?>.</strong>
        All rights reserved.
    </footer>

</div>

<?php /* ── Shared HTMX modal host ───────────────────────────────────────── */ ?>
<?php /* Trigger with: hx-get="…" hx-target="#app-modal-content" */ ?>
<div class="modal fade" id="app-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down" id="app-modal-dialog">
        <div class="modal-content" id="app-modal-content"></div>
    </div>
</div>

<script>
    // Theme button: switch between light and dark, and remember it
    (function () {
        const root = document.documentElement;
        const btn = document.getElementById('theme-toggle');
        const icon = btn?.querySelector('i');
        const paint = () => {
            if (icon) icon.className = root.getAttribute('data-bs-theme') === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
        };
        paint();
        btn?.addEventListener('click', (e) => {
            e.preventDefault();
            const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-bs-theme', next);
            localStorage.setItem('theme', next);
            paint();
        });
    })();
</script>

</body>
</html>
