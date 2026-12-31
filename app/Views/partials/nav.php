<?php
/**
 * app/Views/partials/nav.php
 *
 * Main navigation bar, included by layouts/main.php.
 * Requires: $currentUserId, $isAdmin (injected by BaseController::render)
 */

use App\Helpers\ViewHelper;

// Count pending turns for nav badge (only query if logged in)
$pendingTurns = 0;
if ($currentUserId) {
    try {
        $db = getDbConnection();
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM `games` g
             JOIN `game_players` gp ON gp.game_id = g.id AND gp.user_id = :uid
             WHERE g.status = 'active'
               AND g.current_player_slot = gp.slot
               AND gp.status = 'active'"
        );
        $stmt->execute([':uid' => $currentUserId]);
        $pendingTurns = (int) $stmt->fetchColumn();
    } catch (\Throwable) {
        $pendingTurns = 0;
    }
}

// Count pending friend requests for badge
$pendingFriends = 0;
if ($currentUserId) {
    try {
        $db = getDbConnection();
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM `friends`
             WHERE `addressee_id` = :uid AND `status` = 'pending'"
        );
        $stmt->execute([':uid' => $currentUserId]);
        $pendingFriends = (int) $stmt->fetchColumn();
    } catch (\Throwable) {
        $pendingFriends = 0;
    }
}
?>

<header class="site-header">
    <div class="container site-header-inner">

        <a href="/" class="site-logo">
            ⚜ <?= h(APP_NAME) ?>
        </a>

        <button class="nav-toggle" aria-label="Toggle navigation" aria-expanded="false" aria-controls="main-nav">
            <span class="nav-toggle-bar"></span>
            <span class="nav-toggle-bar"></span>
            <span class="nav-toggle-bar"></span>
        </button>

        <nav class="main-nav" id="main-nav" role="navigation" aria-label="Main navigation">

            <?php if ($currentUserId): ?>
                <a href="/dashboard"
                   class="nav-link <?= ViewHelper::activeIf('/dashboard') ?>">
                    Dashboard
                    <?php if ($pendingTurns > 0): ?>
                        <span class="badge badge-warning" title="<?= $pendingTurns ?> pending turn(s)"><?= $pendingTurns ?></span>
                    <?php endif; ?>
                </a>

                <a href="/game/new"
                   class="nav-link <?= ViewHelper::activeIf('/game/new') ?>">
                    New Game
                </a>

                <a href="/friends"
                   class="nav-link <?= ViewHelper::activeIf('/friends') ?>">
                    Friends
                    <?php if ($pendingFriends > 0): ?>
                        <span class="badge badge-info" title="<?= $pendingFriends ?> request(s)"><?= $pendingFriends ?></span>
                    <?php endif; ?>
                </a>

                <a href="/how-to-play"
                   class="nav-link <?= ViewHelper::activeIf('/how-to-play') ?>">
                    How to Play
                </a>

                <a href="/profile"
                   class="nav-link <?= ViewHelper::activeIf('/profile') ?>">
                    Profile
                </a>

                <?php if ($isAdmin): ?>
                    <a href="/admin"
                       class="nav-link nav-link-admin <?= ViewHelper::activeIf('/admin') ?>">
                        Admin
                    </a>
                <?php endif; ?>

                <a href="/logout" class="nav-link nav-link-logout">
                    Sign Out
                </a>

            <?php else: ?>

                <a href="/how-to-play" class="nav-link <?= ViewHelper::activeIf('/how-to-play') ?>">How to Play</a>
                <a href="/login"  class="nav-link <?= ViewHelper::activeIf('/login') ?>">Sign In</a>
                <a href="/register" class="nav-link nav-link-cta <?= ViewHelper::activeIf('/register') ?>">Register</a>

            <?php endif; ?>

        </nav>

    </div>
</header>
