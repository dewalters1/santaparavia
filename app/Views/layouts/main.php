<?php
if (!function_exists('h')) {
    require_once BASE_PATH . '/app/Helpers/ViewHelper.php';
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="title" content="Santa Paravia and Fiumaccio – Play the Classic Renaissance Strategy Game Online">
    <meta name="description" content="Play Santa Paravia and Fiumaccio online – a classic Renaissance city‑state strategy game from 1978. Manage grain, taxes, armies, and rise from Sir to King.">
    <meta name="csrf-token" content="<?= h($_SESSION['csrf_token'] ?? '') ?>">
    <meta property="og:title" content="Santa Paravia and Fiumaccio – Play the Classic Renaissance Strategy Game Online" />
    <meta property="og:type" content="website" />
    <meta property="og:url" content="https://santaparavia.online" />
    <meta property="og:image" content="https://santaparavia.online/img/SantaParaviaAndFiumaccio.webp" />
    <meta property="og:description" content="Play Santa Paravia and Fiumaccio online – a classic Renaissance city‑state strategy game from 1978. Manage grain, taxes, armies, and rise from Sir to King." />
    <meta property="og:site_name" content="Santa Paravia and Fiumaccio" />
    <title><?= h($title ?? 'Dashboard') ?> – <?= h(APP_NAME) ?></title>
    <!-- Preconnect for Google Fonts (Uncial Antiqua + IM Fell English) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <?php if (defined('CSP_NONCE')): ?>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Uncial+Antiqua&family=IM+Fell+English:ital@0;1&family=IM+Fell+English+SC&display=swap" nonce="<?= CSP_NONCE ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "VideoGame",
      "@id": "https://santaparavia.online/#videogame",
      "name": "Santa Paravia and Fiumaccio",
      "alternateName": "Santa Paravia Online",
      "url": "https://santaparavia.online/",
      "description": "Santa Paravia and Fiumaccio is a classic Renaissance city-state strategy game originally released in 1978, now playable online with multiplayer and AI opponents. Manage grain, taxes, armies, and rise from Sir to King.",
      "genre": ["Strategy", "Simulation"],
      "gamePlatform": "Web Browser",
      "playMode": ["MultiPlayer", "SinglePlayer"],
      "numberOfPlayers": {
        "@type": "QuantitativeValue",
        "minValue": 1,
        "maxValue": 6
      },
      "creator": {
        "@type": "Person",
        "name": "George Blank"
      },
      "datePublished": "1978",
      "publisher": {
        "@type": "Organization",
        "name": "Santa Paravia Online",
        "url": "https://santaparavia.online/"
      },
      "applicationCategory": "Game",
      "operatingSystem": "Any"
    }
    </script>
</head>
<body class="layout-main">

<?php require BASE_PATH . '/app/Views/partials/nav.php'; ?>

<main class="main-content" id="main-content">
    <div class="container">

        <?php require BASE_PATH . '/app/Views/partials/alerts.php'; ?>

        <?= $content ?>

    </div>
</main>

<footer class="site-footer">
    <div class="container">
        <p>
            Anno Domini <?= date('Y') ?> &nbsp;✦&nbsp;
            <?= h(APP_NAME) ?> &nbsp;✦&nbsp;
            Original game &copy; 1978, 2000 George Blank
        </p>
        <p class="footer-sub">
            <a href="/dashboard">Dashboard</a>
            &nbsp;&middot;&nbsp;
            <a href="/how-to-play">How to Play</a>
            &nbsp;&middot;&nbsp;
            <a href="/profile">Profile</a>
            &nbsp;&middot;&nbsp;
            <a href="/friends">Friends</a>
            &nbsp;&middot;&nbsp;
            <a href="/support">Support</a>
        </p>
    </div>
</footer>

<script src="<?= asset('js/app.js') ?>"></script>
<?php if (!empty($extraJs)): ?>
    <?php foreach ((array)$extraJs as $jsFile): ?>
        <script src="<?= asset($jsFile) ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
