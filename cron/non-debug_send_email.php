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
    $emailService = new \App\Services\EmailService();
    $sent         = $emailService->sendDue();
    echo "[" . date('Y-m-d H:i:s') . "] send_email: sent {$sent} email(s).\n";
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] send_email ERROR: " . $e->getMessage() . "\n";
    error_log('[cron/send_email] ' . $e->getMessage());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
