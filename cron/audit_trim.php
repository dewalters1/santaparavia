<?php

/**
 * cron/audit_trim.php
 *
 * Removes audit_log entries older than 365 days.
 *
 * Schedule: weekly (e.g. Sundays at 03:00 UTC)
 *   0 3 * * 0 php /var/www/paravia/cron/audit_trim.php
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

$lockFile = sys_get_temp_dir() . '/paravia_audit_trim.lock';
$lock     = fopen($lockFile, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "[" . date('Y-m-d H:i:s') . "] audit_trim: already running, skipping.\n";
    exit(0);
}

try {
    $auditModel = new \App\Models\AuditLogModel();
    $deleted    = $auditModel->trimOld(365);

    echo "[" . date('Y-m-d H:i:s') . "] audit_trim: removed {$deleted} audit log entries older than 365 days.\n";

} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] audit_trim ERROR: " . $e->getMessage() . "\n";
    error_log('[cron/audit_trim] ' . $e->getMessage());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
