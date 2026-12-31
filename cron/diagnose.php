<?php

/**
 * cron/diagnose.php — read-only health check.
 *
 * Run from the command line (or via cPanel's cron "run now"):
 *
 *     php /path/to/cron/diagnose.php
 *
 * Reports whether the migrations have been applied, whether the schema matches
 * what the code expects, and what the most recent errors were. Changes nothing.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('CRON_CONTEXT', true);

require_once BASE_PATH . '/app/bootstrap_env.php';
require_once BASE_PATH . '/app/config/app.php';
require_once BASE_PATH . '/app/config/database.php';

$ok   = "  [ ok ]  ";
$warn = "  [warn]  ";
$bad  = "  [FAIL]  ";

echo "\nSanta Paravia — configuration and schema check\n";
echo str_repeat('-', 62) . "\n";

echo "PHP version: " . PHP_VERSION . "\n";
if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    echo $bad . "This application requires PHP 8.0 or newer.\n";
}

foreach (['pdo_mysql', 'mbstring', 'curl', 'openssl'] as $ext) {
    echo (extension_loaded($ext) ? $ok : $bad) . "extension {$ext}\n";
}

foreach ([
    'MIN_REGISTRATION_AGE',
    'MIN_BIRTH_YEAR',
    'REGISTER_CHECK_EMAIL_DNS',
    'UNVERIFIED_ACCOUNT_TTL_DAYS',
    'RATE_REGISTER_MAX',
    'TURNSTILE_SECRET_KEY',
] as $const) {
    if (!defined($const)) {
        echo $bad . "constant {$const} is not defined — app/config/app.php is out of date\n";
        continue;
    }
    $value = constant($const);
    if ($const === 'TURNSTILE_SECRET_KEY') {
        echo ($value === '' ? $warn . "TURNSTILE_SECRET_KEY is empty — CAPTCHA blocks signups in production\n"
                            : $ok . "TURNSTILE_SECRET_KEY is set\n");
        continue;
    }
    echo $ok . "{$const} = " . var_export($value, true) . "\n";
}

echo str_repeat('-', 62) . "\n";

try {
    $pdo = getDbConnection();
    echo $ok . "database connection\n";
} catch (Throwable $e) {
    echo $bad . "database connection: " . $e->getMessage() . "\n";
    exit(1);
}

/** Does a column exist? */
$hasColumn = static function (PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
};

if ($hasColumn($pdo, 'login_attempts', 'action')) {
    echo $ok . "login_attempts.action exists (migration 002 applied)\n";
} else {
    echo $warn . "login_attempts.action is MISSING — run:\n"
        . "            mysql -u USER -p DBNAME < database/migrations/002_registration_integrity.sql\n"
        . "            Sign-in still works, but the registration rate limit is inactive.\n";
}

$stmt = $pdo->query(
    "SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_active'"
);
$default = $stmt->fetchColumn();
echo ((string) $default === '0' ? $ok : $warn)
    . "users.is_active default = " . var_export($default, true)
    . ((string) $default === '0' ? "\n" : " (should be 0 — run migration 002)\n");

$counts = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS total,
        (SELECT COUNT(*) FROM users WHERE is_active = 1) AS active,
        (SELECT COUNT(*) FROM users WHERE is_active = 0 AND email_verified_at IS NULL) AS unverified,
        (SELECT COUNT(*) FROM users WHERE is_active = 0 AND email_verified_at IS NULL
                                      AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)) AS purgeable"
)->fetch();

echo str_repeat('-', 62) . "\n";
printf("  users: %d total, %d active, %d unverified (%d older than 7 days)\n",
    $counts['total'], $counts['active'], $counts['unverified'], $counts['purgeable']);

$orphans = (int) $pdo->query(
    "SELECT COUNT(*) FROM users u
      WHERE u.is_active = 0
        AND NOT EXISTS (SELECT 1 FROM email_verification v WHERE v.user_id = u.id)"
)->fetchColumn();
echo ($orphans === 0 ? $ok : $warn)
    . "{$orphans} inactive account(s) with no verification token "
    . "(created by the old non-transactional path)\n";

$noAudit = (int) $pdo->query(
    "SELECT COUNT(*) FROM users u
      WHERE NOT EXISTS (
        SELECT 1 FROM audit_log a WHERE a.target_id = u.id AND a.action = 'register')"
)->fetchColumn();
echo ($noAudit === 0 ? $ok : $warn)
    . "{$noAudit} account(s) with no 'register' audit entry — review these; they "
    . "did not come through the signup form\n";

echo str_repeat('-', 62) . "\n";
echo "Recent errors (logs/sp_errors.log, last 10 lines):\n";
$log = BASE_PATH . '/logs/sp_errors.log';
if (is_readable($log)) {
    $lines = array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -10);
    foreach ($lines as $line) {
        echo '    ' . mb_substr($line, 0, 160) . "\n";
    }
} else {
    echo "    (not readable)\n";
}
echo "\n";
