<?php

/**
 * app/Middleware/CsrfMiddleware.php
 *
 * Synchroniser-token CSRF protection.
 *
 * - Token is generated once per session and stored in $_SESSION['csrf_token'].
 * - Every state-changing request (POST/PUT/DELETE/PATCH) must supply the token
 *   either in the request body (_csrf_token) or in the X-CSRF-Token header
 *   (for AJAX).
 * - Token is rotated after each successful verification to limit replay window.
 * - Provides static helpers for view templates to embed the token.
 */

declare(strict_types=1);

namespace App\Middleware;

class CsrfMiddleware
{
    private const TOKEN_KEY    = 'csrf_token';
    private const FIELD_NAME   = '_csrf_token';
    private const HEADER_NAME  = 'HTTP_X_CSRF_TOKEN';
    private const TOKEN_LENGTH = 32; // bytes → 64 hex chars

    // ── Verification ──────────────────────────────────────────────────────────

    /**
     * Verify the CSRF token on the current request.
     * Aborts with 419 if the token is missing or invalid.
     */
    public static function verify(): void
    {
        $sessionToken = $_SESSION[self::TOKEN_KEY] ?? null;

        if ($sessionToken === null) {
            self::fail('CSRF token missing from session.');
        }

        // Accept token from POST body or X-CSRF-Token header
        $submittedToken = $_POST[self::FIELD_NAME]
                       ?? $_SERVER[self::HEADER_NAME]
                       ?? null;

        if ($submittedToken === null) {
            self::fail('CSRF token not submitted.');
        }

        if (!hash_equals($sessionToken, $submittedToken)) {
            self::fail('CSRF token mismatch.');
        }

        // Rotate token after successful verification
        self::rotate();
    }

    // ── Token management ──────────────────────────────────────────────────────

    /**
     * Return the current session CSRF token, generating one if absent.
     */
    public static function token(): string
    {
        if (empty($_SESSION[self::TOKEN_KEY])) {
            self::rotate();
        }

        return $_SESSION[self::TOKEN_KEY];
    }

    /**
     * Generate a new token and store it in the session.
     */
    public static function rotate(): void
    {
        $_SESSION[self::TOKEN_KEY] = bin2hex(random_bytes(self::TOKEN_LENGTH));
    }

    /**
     * Render a hidden HTML input field containing the CSRF token.
     * Use in view templates: <?= CsrfMiddleware::field() ?>
     */
    public static function field(): string
    {
        $token = htmlspecialchars(self::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name  = self::FIELD_NAME;

        return "<input type=\"hidden\" name=\"{$name}\" value=\"{$token}\">";
    }

    /**
     * Return the POST field name used for the token.
     */
    public static function fieldName(): string
    {
        return self::FIELD_NAME;
    }

    // ── Failure handler ───────────────────────────────────────────────────────

    private static function fail(string $reason): never
    {
        // Log for diagnostics without exposing detail to client
        error_log("[CSRF] Validation failed: {$reason} URI=" . ($_SERVER['REQUEST_URI'] ?? ''));

        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
               && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        $isApi  = str_starts_with(
            parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '',
            '/api/'
        );

        if ($isAjax || $isApi) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'CSRF token invalid or expired.', 'code' => 419]);
            exit;
        }

        // For regular form submissions, flash an error and redirect back
        http_response_code(419);
        $_SESSION['flash_error'] = 'Your form session has expired. Please try again.';
        $referer = $_SERVER['HTTP_REFERER'] ?? '/';
        header("Location: {$referer}");
        exit;
    }
}
