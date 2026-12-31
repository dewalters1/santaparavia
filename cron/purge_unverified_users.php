<?php

/**
 * cron/purge_unverified_users.php
 *
 * Removes accounts that were created but never verified.
 *
 * Registration inserts a user with is_active = 0 and a verification token that
 * expires after 24 hours. Nothing previously deleted those rows, so abandoned,
 * bot-generated and undeliverable signups accumulated forever — and, because
 * username and email are unique, permanently blocked the real owner of that
 * name or address from registering.
 *
 * Related email_verification rows are removed by ON DELETE CASCADE.
 * Verified or active accounts are never touched.
 *
 * Schedule: daily at 03:20 UTC
 *   20 3 * * * php /var/www/paravia/cron/purge_unverified_users.php >> /var/www/paravia/logs/cleanup.log 2>&1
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
            if (file_exists($file)) {
                require_once $file;
            }
            return;
        }
    }
});

/**
 * Rotate any log file larger than $maxBytes, keeping $keep compressed copies.
 */
function rotateLogs(string $dir, int $maxBytes, int $keep, bool $dryRun): void
{
    foreach (glob($dir . '/*.log') ?: [] as $log) {
        $size = @filesize($log);
        if ($size === false || $size <= $maxBytes) {
            continue;
        }

        $mb = round($size / 1048576, 1);
        if ($dryRun) {
            echo '[' . date('Y-m-d H:i:s') . '] purge_unverified_users: DRY RUN — would rotate '
                . basename($log) . " ({$mb} MB)\n";
            continue;
        }

        // Shift existing archives along: .2.gz → .3.gz, .1.gz → .2.gz …
        @unlink("{$log}.{$keep}.gz");
        for ($i = $keep - 1; $i >= 1; $i--) {
            if (file_exists("{$log}.{$i}.gz")) {
                @rename("{$log}.{$i}.gz", $log . '.' . ($i + 1) . '.gz');
            }
        }

        $handle = @fopen($log, 'r');
        $gz     = @gzopen("{$log}.1.gz", 'wb9');
        if ($handle && $gz) {
            while (!feof($handle)) {
                gzwrite($gz, (string) fread($handle, 262144));
            }
            gzclose($gz);
            fclose($handle);
            file_put_contents($log, '');   // truncate in place; keeps the inode
            echo '[' . date('Y-m-d H:i:s') . '] purge_unverified_users: rotated '
                . basename($log) . " ({$mb} MB archived)\n";
        } else {
            if ($handle) { fclose($handle); }
            if ($gz) { gzclose($gz); }
            echo '[' . date('Y-m-d H:i:s') . '] purge_unverified_users: could not rotate '
                . basename($log) . "\n";
        }
    }
}

$lockFile = sys_get_temp_dir() . '/paravia_purge_unverified.lock';
$lock     = fopen($lockFile, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo '[' . date('Y-m-d H:i:s') . "] purge_unverified_users: already running, skipping.\n";
    exit(0);
}

// --dry-run lists what would be deleted without changing anything.
$dryRun = in_array('--dry-run', $argv ?? [], true);
$ttlDays = defined('UNVERIFIED_ACCOUNT_TTL_DAYS') ? UNVERIFIED_ACCOUNT_TTL_DAYS : 7;

try {
    $pdo = getDbConnection();

    $stmt = $pdo->prepare(
        "SELECT `id`, `username`, `email`, `created_at`
           FROM `users`
          WHERE `is_active` = 0
            AND `email_verified_at` IS NULL
            AND `created_at` < DATE_SUB(NOW(), INTERVAL :days DAY)
          ORDER BY `created_at`"
    );
    $stmt->execute([':days' => $ttlDays]);
    $stale = $stmt->fetchAll();

    if ($stale === []) {
        echo '[' . date('Y-m-d H:i:s') . "] purge_unverified_users: nothing to remove.\n";
    } elseif ($dryRun) {
        echo '[' . date('Y-m-d H:i:s') . '] purge_unverified_users: DRY RUN — '
            . count($stale) . " account(s) would be removed:\n";
        foreach ($stale as $row) {
            echo "    #{$row['id']} {$row['username']} <{$row['email']}> created {$row['created_at']}\n";
        }
    } else {
        $removed = (new \App\Models\UserModel())->purgeUnverified($ttlDays);

        foreach ($stale as $row) {
            echo '[' . date('Y-m-d H:i:s') . "] purge_unverified_users: removed #{$row['id']} "
                . "{$row['username']} <{$row['email']}> (created {$row['created_at']})\n";
        }

        echo '[' . date('Y-m-d H:i:s') . "] purge_unverified_users: removed {$removed} unverified "
            . "account(s) older than {$ttlDays} day(s).\n";
    }

    // Prune rate-limit rows that are past every configured window.
    $maxWindow = max(
        defined('RATE_LOGIN_WINDOW') ? RATE_LOGIN_WINDOW : 900,
        defined('RATE_REGISTER_WINDOW') ? RATE_REGISTER_WINDOW : 3600
    );
    $attemptStmt = $pdo->prepare(
        "DELETE FROM `login_attempts`
          WHERE `attempted_at` < DATE_SUB(NOW(), INTERVAL :window SECOND)"
    );
    $attemptStmt->execute([':window' => $maxWindow * 2]);

    echo '[' . date('Y-m-d H:i:s') . '] purge_unverified_users: pruned '
        . $attemptStmt->rowCount() . " stale rate-limit rows.\n";

    // Rotate oversized log files. logs/email.log had grown past 40 MB, which
    // makes the error trail from a failed signup effectively unreadable.
    rotateLogs(BASE_PATH . '/logs', 8 * 1024 * 1024, 3, $dryRun);

} catch (\Throwable $e) {
    echo '[' . date('Y-m-d H:i:s') . '] purge_unverified_users ERROR: ' . $e->getMessage() . "\n";
    error_log('[cron/purge_unverified_users] ' . $e->getMessage());
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
