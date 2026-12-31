<?php

/**
 * app/Middleware/AdminMiddleware.php
 *
 * Enforces that the current user is authenticated AND has is_admin = 1.
 * Runs AuthMiddleware first so all session/timeout checks apply.
 * Returns 403 Forbidden for authenticated non-admin users.
 */

declare(strict_types=1);

namespace App\Middleware;

class AdminMiddleware
{
    /**
     * Run the admin guard. Exits via redirect or 403 on failure.
     */
    public static function handle(): void
    {
        // Auth check first (handles redirect to login if unauthenticated)
        AuthMiddleware::handle();

        // Must be an admin
        if (empty($_SESSION['is_admin']) || $_SESSION['is_admin'] != 1) {
            self::forbidden();
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function forbidden(): never
    {
        http_response_code(403);

        $viewFile = BASE_PATH . '/app/Views/errors/403.php';
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo '<!DOCTYPE html><html><head><title>403 Forbidden</title></head>'
               . '<body><h1>403 – Forbidden</h1>'
               . '<p>You do not have permission to access this page.</p>'
               . '<p><a href="/dashboard">Return to dashboard</a></p></body></html>';
        }

        exit;
    }
}
