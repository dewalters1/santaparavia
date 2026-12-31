<?php

/**
 * app/Helpers/SessionHelper.php
 *
 * Centralises all session management:
 *   - Secure session start (HttpOnly, Secure, SameSite=Strict)
 *   - Authentication state read/write
 *   - Session regeneration on privilege change
 *   - Flash message helpers (one-request lifetime)
 *   - Session destroy / logout
 */

declare(strict_types=1);

namespace App\Helpers;

class SessionHelper
{
    // ── Bootstrap ─────────────────────────────────────────────────────────────

    /**
     * Start the session with hardened cookie parameters.
     * Safe to call multiple times (no-op if already active).
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure   = (APP_ENV === 'production');
        $lifetime = 0; // Browser-session cookie; idle/absolute enforced in PHP

        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path'     => '/',
            'domain'   => '',          // current domain only
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        session_name('paravia_session');
        session_start();

        // Seed timestamps on brand-new sessions
        if (empty($_SESSION['session_started_at'])) {
            $_SESSION['session_started_at'] = time();
            $_SESSION['last_activity']      = time();
        }
    }

    // ── Authentication state ──────────────────────────────────────────────────

    /**
     * Return true if a fully authenticated user is in session.
     * Does NOT check MFA completion – that is AuthMiddleware's job.
     */
    public static function isAuthenticated(): bool
    {
        return !empty($_SESSION['user_id']) && !empty($_SESSION['authenticated']);
    }

    /**
     * Persist the authenticated user into the session.
     * Regenerates the session ID to prevent fixation attacks.
     *
     * @param array<string,mixed> $user  Row from the users table
     * @param bool $mfaRequired          True when a TOTP step is still needed
     */
    public static function login(array $user, bool $mfaRequired = false): void
    {
        // Regenerate ID before writing sensitive data
        session_regenerate_id(true);

        $_SESSION['user_id']            = (int) $user['id'];
        $_SESSION['username']           = $user['username'];
        $_SESSION['is_admin']           = (bool) ($user['is_admin'] ?? false);
        $_SESSION['authenticated']      = !$mfaRequired;
        $_SESSION['mfa_required']       = $mfaRequired;
        $_SESSION['mfa_verified']       = false;
        $_SESSION['ip_address']         = self::getClientIp();
        $_SESSION['user_agent_hash']    = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION['last_activity']      = time();
        $_SESSION['session_started_at'] = time();
    }

    /**
     * Mark MFA as complete and fully authenticate the session.
     */
    public static function completeMfa(): void
    {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['mfa_verified']  = true;
        $_SESSION['mfa_required']  = false;
    }

    /**
     * Return the currently authenticated user ID, or null.
     */
    public static function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /**
     * Return the currently authenticated username, or null.
     */
    public static function username(): ?string
    {
        return $_SESSION['username'] ?? null;
    }

    /**
     * Return true if the current user is an admin.
     */
    public static function isAdmin(): bool
    {
        return !empty($_SESSION['is_admin']);
    }

    // ── Logout / destroy ──────────────────────────────────────────────────────

    /**
     * Fully destroy the session and clear the cookie.
     */
    public static function destroy(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            // Remove all session data
            $_SESSION = [];

            // Delete the session cookie from the browser
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => 'Strict',
                ]
            );

            session_destroy();
        }
    }

    // ── Flash messages ────────────────────────────────────────────────────────

    /**
     * Store a flash message (persists for exactly one subsequent request).
     *
     * @param string $type  'success' | 'error' | 'warning' | 'info'
     */
    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][$type][] = $message;
    }

    /**
     * Retrieve and clear all flash messages.
     *
     * @return array<string, string[]>  Keyed by type
     */
    public static function getFlash(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $messages;
    }

    /**
     * Check if there are any flash messages of a given type without consuming them.
     */
    public static function hasFlash(string $type): bool
    {
        return !empty($_SESSION['_flash'][$type]);
    }

    // ── Intended URL ──────────────────────────────────────────────────────────

    /**
     * Pull the URL the user was trying to reach before being redirected to login.
     * Defaults to /dashboard.
     */
    public static function pullIntendedUrl(string $default = '/dashboard'): string
    {
        $url = $_SESSION['intended_url'] ?? $default;
        unset($_SESSION['intended_url']);
        return $url;
    }

    // ── Convenience: legacy flash keys ───────────────────────────────────────
    // Many controllers may write flash_error / flash_success directly;
    // normalise those into the structured flash array on first read.

    /**
     * Collect both structured flash messages and legacy scalar flash keys.
     *
     * @return array<string, string[]>
     */
    public static function consumeAllFlash(): array
    {
        $messages = self::getFlash();

        foreach (['success', 'error', 'warning', 'info'] as $type) {
            $legacyKey = "flash_{$type}";
            if (!empty($_SESSION[$legacyKey])) {
                $messages[$type][] = $_SESSION[$legacyKey];
                unset($_SESSION[$legacyKey]);
            }
        }

        return $messages;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
