<?php

/**
 * app/Middleware/AuthMiddleware.php
 *
 * Ensures the current request is made by an authenticated, verified user.
 * Checks session validity, IP/UA binding, idle timeout, and absolute lifetime.
 * Redirects to /login on any failure.
 */

declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\SessionHelper;

class AuthMiddleware
{
    /**
     * Run the auth guard. Exits via redirect if the check fails.
     */
    public static function handle(): void
    {
        // Must have a valid authenticated session
        if (!SessionHelper::isAuthenticated()) {
            self::redirectToLogin();
        }

        $now = time();

        // ── Idle timeout ──────────────────────────────────────────────────────
        $lastActivity = $_SESSION['last_activity'] ?? 0;
        if (($now - $lastActivity) > SESSION_LIFETIME) {
            self::expireSession('Your session has expired due to inactivity. Please log in again.');
        }

        // ── Absolute session lifetime ─────────────────────────────────────────
        $sessionStart = $_SESSION['session_started_at'] ?? $now;
        if (($now - $sessionStart) > SESSION_ABSOLUTE) {
            self::expireSession('Your session has expired. Please log in again.');
        }

        // ── IP address binding ────────────────────────────────────────────────
        // NOTE: Disabled on GoDaddy shared hosting — their load balancer rotates
        // the client IP between requests, making strict IP binding unworkable.
        // Protection is provided by SameSite=Strict cookies + short session lifetime.
        //
        // $storedIp = $_SESSION['ip_address'] ?? null;
        // $currentIp = self::getClientIp();
        // if ($storedIp !== null && $storedIp !== $currentIp) {
        //     self::expireSession('Session security check failed. Please log in again.');
        // }

        // ── User-agent binding ────────────────────────────────────────────────
        // NOTE: Only check that the UA exists, not an exact match — minor UA
        // changes (browser updates mid-session) should not log the user out.
        $storedUaHash  = $_SESSION['user_agent_hash'] ?? null;
        $currentUaHash = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($storedUaHash !== null && !hash_equals($storedUaHash, $currentUaHash)) {
            self::expireSession('Session security check failed. Please log in again.');
        }

        // ── MFA gate ──────────────────────────────────────────────────────────
        // If MFA is required but not yet verified, send to MFA step
        if (
            isset($_SESSION['mfa_required']) &&
            $_SESSION['mfa_required'] === true &&
            empty($_SESSION['mfa_verified'])
        ) {
            $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '/';
            if ($uri !== '/login/mfa') {
                header('Location: /login/mfa');
                exit;
            }
        }

        // ── Refresh last activity ─────────────────────────────────────────────
        $_SESSION['last_activity'] = $now;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function redirectToLogin(): never
    {
        // Store the originally requested URL so we can redirect back after login
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '/';
        if ($uri !== '/login') {
            $_SESSION['intended_url'] = $uri;
        }
        header('Location: /login');
        exit;
    }

    private static function expireSession(string $flashMessage): never
    {
        SessionHelper::destroy();
        SessionHelper::start();
        $_SESSION['flash_error'] = $flashMessage;
        header('Location: /login');
        exit;
    }

    private static function getClientIp(): string
    {
        // Respect a trusted reverse-proxy header if set
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
