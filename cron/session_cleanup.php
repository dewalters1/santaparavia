<?php

/**
 * cron/session_cleanup.php
 *
 * Deletes expired sessions from the `sessions` table.
 * A session is considered expired when last_activity is older than
 * SESSION_LIFETIME seconds, or created_at is older than SESSION_ABSOLUTE.
 *
 * Schedule: every hour
 *   0 * * * * php /var/www/paravia/cron/session_cleanup.php
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('CRON_CONTEXT', true);

require_once BASE_PATH . '/app/bootstrap_env.php';
require_once BASE_PATH . '/app/config/app.php';
require_once BASE_PATH . '/app/config/database.php';

$lockFile = sys_get_temp_dir() . '/paravia_session_cleanup.lock';
$lock     = fopen($lockFile, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "[" . date('Y-m-d H:i:s') . "] session_cleanup: already running, skipping.\n";
    exit(0);
}

try {
    $pdo = getDbConnection();

    // Delete sessions idle for longer than SESSION_LIFETIME
    $idleStmt = $pdo->prepare(
        "DELETE FROM `sessions`
         WHERE `last_activity` < DATE_SUB(NOW(), INTERVAL :idle SECOND)"
    );
    $idleStmt->execute([':idle' => SESSION_LIFETIME]);
    $idleDeleted = $idleStmt->rowCount();

    // Delete sessions older than SESSION_ABSOLUTE
    $absStmt = $pdo->prepare(
        "DELETE FROM `sessions`
         WHERE `created_at` < DATE_SUB(NOW(), INTERVAL :abs SECOND)"
    );
    $absStmt->execute([':abs' => SESSION_ABSOLUTE]);
    $absDeleted = $absStmt->rowCount();

    // Also prune stale login_attempts
    $attemptsStmt = $pdo->prepare(
        "DELETE FROM `login_attempts`
         WHERE `attempted_at` < DATE_SUB(NOW(), INTERVAL 2 HOUR)"
    );
    $attemptsStmt->execute();
    $attemptsDeleted = $attemptsStmt->rowCount();

    echo "[" . date('Y-m-d H:i:s') . "] session_cleanup: removed {$idleDeleted} idle + {$absDeleted} absolute sessions, {$attemptsDeleted} old login attempts.\n";

} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] session_cleanup ERROR: " . $e->getMessage() . "\n";
    error_log('[cron/session_cleanup] ' . $e->getMessage());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
