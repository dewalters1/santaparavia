<?php
if (!function_exists('h')) {
    require_once BASE_PATH . '/app/Helpers/ViewHelper.php';
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($title ?? 'Admin') ?> – <?= h(APP_NAME) ?> Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="layout-admin">

<header class="admin-header">
    <div class="container admin-header-inner">
        <div class="admin-brand">
            <a href="/admin">⚜ <?= h(APP_NAME) ?> — Admin</a>
        </div>
        <nav class="admin-top-nav">
            <a href="/dashboard">← Player Dashboard</a>
            <a href="/logout">Logout</a>
        </nav>
    </div>
</header>

<div class="admin-layout container">

    <aside class="admin-sidebar">
        <nav class="admin-nav">
            <p class="admin-nav-heading">Administration</p>
            <a href="/admin"
               class="admin-nav-link <?= \App\Helpers\ViewHelper::activeIf('/admin') === 'active' && ($_SERVER['REQUEST_URI'] ?? '') === '/admin' ? 'active' : '' ?>">
                Dashboard
            </a>
            <a href="/admin/users"
               class="admin-nav-link <?= \App\Helpers\ViewHelper::activeIf('/admin/users') ?>">
                User Management
            </a>
            <a href="/admin/settings"
               class="admin-nav-link <?= \App\Helpers\ViewHelper::activeIf('/admin/settings') ?>">
                Game Settings
            </a>
            <a href="/admin/maintenance"
               class="admin-nav-link <?= \App\Helpers\ViewHelper::activeIf('/admin/maintenance') ?>">
                Maintenance
            </a>
            <a href="/admin/audit-log"
               class="admin-nav-link <?= \App\Helpers\ViewHelper::activeIf('/admin/audit-log') ?>">
                Audit Log
            </a>
            <a href="/admin/email-queue"
               class="admin-nav-link <?= \App\Helpers\ViewHelper::activeIf('/admin/email-queue') ?>">
                Email Queue
            </a>
            <a href="/admin/known-issues"
               class="admin-nav-link <?= \App\Helpers\ViewHelper::activeIf('/admin/known-issues') ?>">
                Known Issues
            </a>
        </nav>
    </aside>

    <main class="admin-main">
        <?php require BASE_PATH . '/app/Views/partials/alerts.php'; ?>
        <div class="admin-content">
            <?= $content ?>
        </div>
    </main>

</div>

<script src="<?= asset('js/app.js') ?>"></script>
<script src="<?= asset('js/admin.js') ?>"></script>
</body>
</html>
