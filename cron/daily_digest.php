<?php

/**
 * cron/daily_digest.php
 *
 * Sends a daily summary email to users whose email_notify_freq = 'daily'.
 * Lists all games where it is their turn.
 *
 * Schedule: daily at 08:00 UTC
 *   0 8 * * * php /var/www/paravia/cron/daily_digest.php
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('CRON_CONTEXT', true);

require_once BASE_PATH . '/app/bootstrap_env.php';
require_once BASE_PATH . '/app/config/app.php';
require_once BASE_PATH . '/app/config/database.php';

spl_autoload_register(function (string $class): void {
    $prefixes = [
        'App\\Models\\'   => BASE_PATH . '/app/Models/',
        'App\\Services\\' => BASE_PATH . '/app/Services/',
        'App\\Helpers\\'  => BASE_PATH . '/app/Helpers/',
    ];
    foreach ($prefixes as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (file_exists($file)) require_once $file;
            return;
        }
    }
});

$lockFile = sys_get_temp_dir() . '/paravia_daily_digest.lock';
$lock     = fopen($lockFile, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "[" . date('Y-m-d H:i:s') . "] daily_digest: already running, skipping.\n";
    exit(0);
}

try {
    $pdo          = getDbConnection();
    $emailService = new \App\Services\EmailService();

    // Find all users with email_notify_freq = 'daily' who have pending turns
    $stmt = $pdo->prepare(
        "SELECT u.id, u.username, u.email,
                GROUP_CONCAT(CONCAT(g.name, ' (', gp.city_state_name, ')') SEPARATOR ', ') AS pending_games,
                COUNT(*) AS pending_count
         FROM `users` u
         JOIN `game_players` gp ON gp.user_id = u.id AND gp.status = 'active'
         JOIN `games` g         ON g.id = gp.game_id
                                AND g.status = 'active'
                                AND g.current_player_slot = gp.slot
         WHERE u.`email_notify_freq` = 'daily'
           AND u.`is_active`         = 1
           AND u.`on_vacation`       = 0
         GROUP BY u.id"
    );
    $stmt->execute();
    $usersWithTurns = $stmt->fetchAll();

    $sent = 0;
    foreach ($usersWithTurns as $row) {
        $emailService->queue(
            $row['email'],
            "Daily Digest: You have {$row['pending_count']} pending turn(s) in Santa Paravia",
            'emails.daily_digest',
            [
                'username'      => $row['username'],
                'pending_games' => $row['pending_games'],
                'pending_count' => $row['pending_count'],
            ],
            $row['username']
        );
        $sent++;
    }

    echo "[" . date('Y-m-d H:i:s') . "] daily_digest: queued {$sent} digest email(s).\n";

} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] daily_digest ERROR: " . $e->getMessage() . "\n";
    error_log('[cron/daily_digest] ' . $e->getMessage());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
