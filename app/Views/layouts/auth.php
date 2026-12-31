<?php
// Ensure view helper functions are available — load explicitly in case
// the autoloader has not yet fired (e.g. on some shared hosting stacks).
if (!function_exists('h')) {
    require_once BASE_PATH . '/app/Helpers/ViewHelper.php';
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($title ?? 'Sign In') ?> – <?= h(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="layout-auth">

<div class="auth-wrapper">

    <div class="auth-brand">
        <a href="/">
            <h1 class="auth-title">📜 <?= h(APP_NAME) ?></h1>
            <p class="auth-subtitle">❧ &nbsp; Online Multiplayer · Italian City-States · Anno Domini 1400 &nbsp; ❧</p>
        </a>
    </div>

    <div class="auth-card">
        <?php require BASE_PATH . '/app/Views/partials/alerts.php'; ?>
        <?= $content ?>
    </div>

    <p class="auth-footer">
        Anno Domini <?= date('Y') ?> &nbsp;✦&nbsp; Original game &copy; 1978, 2000 George Blank
    </p>

</div>

<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
