<?php

/**
 * cron/send_email.php
 *
 * Processes pending emails from the email_queue table.
 * Schedule: every 5 minutes
 *   * /5 * * * * php /var/www/paravia/cron/send_email.php >> /var/log/paravia_email.log 2>&1
 *
 * Uses file-based locking to prevent concurrent execution.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('CRON_CONTEXT', true);

require_once BASE_PATH . '/app/bootstrap_env.php';
require_once BASE_PATH . '/app/config/app.php';
require_once BASE_PATH . '/app/config/database.php';
require_once BASE_PATH . '/app/Helpers/ViewHelper.php';
require_once BASE_PATH . '/vendor/phpmailer/phpmailer/src/PHPMailerAutoload.php';

// ── Autoloader ────────────────────────────────────────────────────────────────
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

// ── File lock ─────────────────────────────────────────────────────────────────
$lockFile = sys_get_temp_dir() . '/paravia_send_email.lock';
$lock     = fopen($lockFile, 'c');

if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "[" . date('Y-m-d H:i:s') . "] send_email: already running, skipping.\n";
    exit(0);
}

// ── Run ───────────────────────────────────────────────────────────────────────
try {
    $ts = date('Y-m-d H:i:s');

    // Step 1: verify DB connection and show current time on both sides
    $pdo = getDbConnection();
    $tzRow = $pdo->query("SELECT NOW() as now, @@session.time_zone as tz")->fetch();
    echo "[{$ts}] DB connection OK | MySQL NOW()={$tzRow['now']} tz={$tzRow['tz']} | PHP date()=" . date('Y-m-d H:i:s') . " tz=" . date_default_timezone_get() . "\n";

    // Step 2: raw query to see what getDue would return
    $raw = $pdo->query(
        "SELECT id, to_email, status, attempts, scheduled_at
         FROM email_queue
         WHERE status = 'pending'
           AND scheduled_at <= NOW()
           AND attempts < 4
         ORDER BY scheduled_at
         LIMIT 50"
    )->fetchAll(\PDO::FETCH_ASSOC);

    echo "[{$ts}] Raw pending rows found: " . count($raw) . "\n";
    foreach ($raw as $r) {
        echo "[{$ts}]   id={$r['id']} to={$r['to_email']} status={$r['status']} attempts={$r['attempts']} scheduled_at={$r['scheduled_at']}\n";
    }

    // Step 2b: dump ALL rows unfiltered so we can see exactly what's there
    $all = $pdo->query(
        "SELECT id, to_email, status, attempts, scheduled_at, NOW() as db_now,
                TIMESTAMPDIFF(SECOND, scheduled_at, NOW()) as seconds_overdue
         FROM email_queue ORDER BY id DESC LIMIT 10"
    )->fetchAll(\PDO::FETCH_ASSOC);

    echo "[{$ts}] All queue rows (unfiltered, last 10):\n";
    foreach ($all as $r) {
        echo "[{$ts}]   id={$r['id']} status={$r['status']} attempts={$r['attempts']} scheduled_at={$r['scheduled_at']} db_now={$r['db_now']} seconds_overdue={$r['seconds_overdue']}\n";
    }

    // Step 3: run the actual service
    $emailService = new \App\Services\EmailService();
    $pending      = (new \App\Models\EmailQueueModel())->getDue(50);
    echo "[{$ts}] EmailQueueModel::getDue() returned: " . count($pending) . " row(s)\n";

    $sent = $emailService->sendDue();
    echo "[{$ts}] send_email: sent {$sent} email(s)\n";

} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] send_email ERROR: " . $e->getMessage() . "\n";
    echo "[" . date('Y-m-d H:i:s') . "] " . $e->getFile() . ":" . $e->getLine() . "\n";
    error_log('[cron/send_email] ' . $e->getMessage());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
