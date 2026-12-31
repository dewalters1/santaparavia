<?php

/**
 * app/config/app.php
 *
 * Application-wide configuration constants and helpers.
 * All sensitive values come from environment variables loaded by
 * public/index.php before this file is included.
 */

declare(strict_types=1);

// ── Timezone ──────────────────────────────────────────────────────────────────
// Force UTC throughout the application so PHP's date() and MySQL's NOW()
// always produce the same value, regardless of the server's local timezone.
date_default_timezone_set('UTC');

// ── Core ─────────────────────────────────────────────────────────────────────
define('APP_ENV',  $_ENV['APP_ENV']  ?? 'production');
define('APP_KEY',  $_ENV['APP_KEY']  ?? '');
define('APP_URL',  rtrim($_ENV['APP_URL'] ?? 'http://localhost', '/'));
define('APP_NAME', 'Santa Paravia and Fiumaccio');
define('APP_DOMAIN', $_ENV['APP_DOMAIN'] ?? parse_url(APP_URL, PHP_URL_HOST) ?? 'localhost');

// ── Session ──────────────────────────────────────────────────────────────────
define('SESSION_LIFETIME',   (int)($_ENV['SESSION_LIFETIME'] ?? 7200));   // seconds idle
define('SESSION_ABSOLUTE',   86400);                                        // 24 h absolute max

// ── Security ─────────────────────────────────────────────────────────────────
define('MFA_ENCRYPTION_KEY', $_ENV['MFA_ENCRYPTION_KEY'] ?? '');
// Keep MFA_ISSUER short (<=12 chars) — long issuers push URI into QR version 9+.
// Version 7 (confirmed working) handles up to 124 bytes; "SantaParavia" keeps all URIs there.
define('MFA_ISSUER', $_ENV['MFA_ISSUER'] ?? 'SantaParavia');
define('BCRYPT_COST',        12);

// ── Email ────────────────────────────────────────────────────────────────────
define('MAIL_HOST',      $_ENV['MAIL_HOST']      ?? '');
define('MAIL_PORT',      (int)($_ENV['MAIL_PORT'] ?? 25));
define('MAIL_USER',      $_ENV['MAIL_USER']      ?? '');
define('MAIL_PASS',      $_ENV['MAIL_PASS']      ?? '');
define('MAIL_FROM_NAME', $_ENV['MAIL_FROM_NAME'] ?? APP_NAME);
// MAIL_FROM_ADDR must be set in .env — fall back to MAIL_USER if omitted,
// but never use example.com (GoDaddy rejects it as spam).
define('MAIL_FROM_ADDR', (function () {
    $addr = $_ENV['MAIL_FROM_ADDR'] ?? $_ENV['MAIL_USER'] ?? '';
    if (empty($addr) || str_ends_with($addr, '@example.com')) {
        $addr = $_ENV['MAIL_USER'] ?? '';
    }
    return $addr ?: 'noreply@' . ($_ENV['APP_DOMAIN'] ?? 'localhost');
})());
// Address where support contact-form submissions are delivered.
define('SUPPORT_EMAIL', $_ENV['SUPPORT_EMAIL'] ?? 'support@santaparavia.online');
// Set to 'true' in .env only when SMTP authentication is required (user+pass).
// GoDaddy's internal relay (relay-hosting.secureserver.net:25) does NOT need auth.
define('MAIL_SMTP_AUTH', filter_var($_ENV['MAIL_SMTP_AUTH'] ?? 'false', FILTER_VALIDATE_BOOLEAN));

// ── Mailgun (preferred over SMTP — uses HTTPS port 443, never blocked) ────────
// MAILGUN_API_KEY : private API key from mailgun.com dashboard (key-xxxx...)
// MAILGUN_DOMAIN  : verified sending domain in Mailgun (e.g. santaparavia.online)
// MAILGUN_REGION  : 'us' (default) or 'eu'
define('MAILGUN_API_KEY', $_ENV['MAILGUN_API_KEY'] ?? '');
define('MAILGUN_DOMAIN',  $_ENV['MAILGUN_DOMAIN']  ?? '');
define('MAILGUN_REGION',  $_ENV['MAILGUN_REGION']  ?? 'us');

// ── Brevo (formerly Sendinblue) Transactional Email API ───────────────────────
// Uses HTTPS port 443 — never blocked by GoDaddy shared hosting firewalls.
// BREVO_API_KEY : API key from Brevo dashboard → SMTP & API → API Keys
// When set, Brevo takes priority over Mailgun and SMTP.
define('BREVO_API_KEY', $_ENV['BREVO_API_KEY'] ?? '');

// ── SMTP2GO Transactional Email API ───────────────────────
// Uses HTTPS port 443 - never blocked by GoDaddy shared hosting firewalls.
// SMTP_API_KEY : API key from SMTP2GO Sending -> API Keys
// When set, SMTP2GO takes priority over Mailgun, Brevo, and SMTP
define('SMTP_API_KEY', $_ENV['SMTP_API_KEY'] ?? '');
define('SMTP_API_HOST', $_ENV['SMTP_API_HOST'] ?? '');

// ── Cloudflare Turnstile CAPTCHA ─────────────────────────────────────────────
// Get keys free at https://dash.cloudflare.com/?to=/:account/turnstile
// Leaving these blank disables CAPTCHA in non-production environments ONLY.
// In production a blank secret now REJECTS the request instead of waving it
// through, so signups cannot silently lose bot protection.
define('TURNSTILE_SITE_KEY',   $_ENV['TURNSTILE_SITE_KEY']   ?? '');
define('TURNSTILE_SECRET_KEY', $_ENV['TURNSTILE_SECRET_KEY'] ?? '');

// ── Rate Limits ───────────────────────────────────────────────────────────────
define('RATE_LOGIN_MAX',          5);   // attempts
define('RATE_LOGIN_WINDOW',       900); // 15 minutes in seconds
define('RATE_REGISTER_MAX',       3);   // registrations per IP per hour
define('RATE_REGISTER_WINDOW',    3600);
define('RATE_PWD_RESET_MAX',      3);   // requests per email per hour
define('RATE_PWD_RESET_WINDOW',   3600);

// ── Registration Integrity ────────────────────────────────────────────────────
// Minimum age, in years, required to hold an account.
define('MIN_REGISTRATION_AGE',    13);

// Earliest plausible birth year; anything older is a typo or placeholder.
define('MIN_BIRTH_YEAR',          1900);

// Verify that the email domain actually has an MX/A record before creating an
// account. Disable only where outbound DNS is unavailable.
define('REGISTER_CHECK_EMAIL_DNS',
    filter_var($_ENV['REGISTER_CHECK_EMAIL_DNS'] ?? 'true', FILTER_VALIDATE_BOOLEAN));

// Days an unverified account may sit in the users table before the purge cron
// removes it and releases its username and email address.
define('UNVERIFIED_ACCOUNT_TTL_DAYS',
    (int) ($_ENV['UNVERIFIED_ACCOUNT_TTL_DAYS'] ?? 7));

// ── Game Constants ────────────────────────────────────────────────────────────
define('GAME_START_YEAR',         1400);
define('GAME_YEAR_OF_DEATH_MIN',  1421);
define('GAME_YEAR_OF_DEATH_MAX',  1455);
define('GAME_MAX_PLAYERS',        6);
define('GAME_TITLE_WIN_LEVEL',    8);   // King / Queen

// Title tracks indexed by level (1–8)
define('GAME_TITLES_MALE', [
    1 => 'Sir',
    2 => 'Baron',
    3 => 'Count',
    4 => 'Marquis',
    5 => 'Duke',
    6 => 'Grand Duke',
    7 => 'Prince',
    8 => 'King',
]);

define('GAME_TITLES_FEMALE', [
    1 => 'Lady',
    2 => 'Baroness',
    3 => 'Countess',
    4 => 'Marquise',
    5 => 'Duchess',
    6 => 'Grand Duchess',
    7 => 'Princess',
    8 => 'Queen',
]);

define('GAME_CITY_STATES', [
    'Santa Paravia',
    'Fiumaccio',
    'Molinetto',
    'Romagna',
    'Torricello',
    'Fontanile',
]);

// ── Error Display ─────────────────────────────────────────────────────────────
if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', BASE_PATH . '/logs/php_errors.log');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    ini_set('log_errors', '1');
    ini_set('error_log', BASE_PATH . '/logs/php_errors.log');
    error_reporting(E_ALL);
}

// ── Timezone ──────────────────────────────────────────────────────────────────
date_default_timezone_set('UTC');
