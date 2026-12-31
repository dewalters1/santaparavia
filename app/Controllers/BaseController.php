<?php

/**
 * app/Controllers/BaseController.php
 *
 * Abstract base class for all controllers.
 * Provides:
 *   - View rendering with layout support
 *   - HTTP redirects
 *   - JSON responses
 *   - Input sanitisation helpers
 *   - Flash message shortcuts
 *   - DB connection accessor
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Middleware\CsrfMiddleware;

abstract class BaseController
{
    // ── View rendering ────────────────────────────────────────────────────────

    /**
     * Render a view template inside a layout.
     *
     * @param string               $view    Dot-notation path relative to /app/Views/
     *                                      e.g. 'auth.login' → app/Views/auth/login.php
     * @param array<string,mixed>  $data    Variables extracted into the view scope
     * @param string               $layout  Layout name (without .php) in /app/Views/layouts/
     */
    protected function render(
        string $view,
        array  $data   = [],
        string $layout = 'main'
    ): void {
        // Ensure global view helpers (h, asset, url) are always available,
        // regardless of whether the autoloader has fired for ViewHelper yet.
        require_once BASE_PATH . '/app/Helpers/ViewHelper.php';

        // Convert dot-notation to path
        $viewFile = BASE_PATH . '/app/Views/' . str_replace('.', '/', $view) . '.php';

        if (!file_exists($viewFile)) {
            throw new \RuntimeException("View not found: {$viewFile}");
        }

        // Make data variables available in the view
        extract($data, EXTR_SKIP);

        // Capture the view output
        ob_start();
        include $viewFile;
        $content = ob_get_clean();

        // Inject standard view globals
        $csrfField    = CsrfMiddleware::field();
        $csrfToken    = CsrfMiddleware::token();
        $flashMessages = SessionHelper::consumeAllFlash();
        $currentUserId = SessionHelper::userId();
        $isAdmin       = SessionHelper::isAdmin();
        $appName       = APP_NAME;
        $appUrl        = APP_URL;

        // Render the layout (which includes $content)
        $layoutFile = BASE_PATH . '/app/Views/layouts/' . $layout . '.php';

        if (!file_exists($layoutFile)) {
            // No layout — output content directly
            echo $content;
            return;
        }

        include $layoutFile;
    }

    /**
     * Render a view with no layout wrapper (for partials / AJAX fragments).
     *
     * @param string              $view
     * @param array<string,mixed> $data
     */
    protected function renderPartial(string $view, array $data = []): void
    {
        $this->render($view, $data, layout: 'none');
    }

    // ── Redirects ─────────────────────────────────────────────────────────────

    /**
     * Issue an HTTP redirect and terminate.
     */
    protected function redirect(string $url, int $code = 302): never
    {
        http_response_code($code);
        header("Location: {$url}");
        exit;
    }

    /**
     * Redirect back to the HTTP referer, or to a fallback URL.
     */
    protected function redirectBack(string $fallback = '/dashboard'): never
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? $fallback;
        $this->redirect($referer);
    }

    // ── JSON responses ────────────────────────────────────────────────────────

    /**
     * Send a JSON response and terminate.
     *
     * @param mixed $data
     */
    protected function json(mixed $data, int $status = 200): never
    {
        // Append the current (possibly just-rotated) CSRF token to every JSON
        // response so the client can refresh its in-page token after each POST,
        // preventing stale-token failures on subsequent requests.
        if (is_array($data) && !isset($data['csrf']) && session_status() === PHP_SESSION_ACTIVE) {
            $data['csrf'] = \App\Middleware\CsrfMiddleware::token();
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Send a JSON error response and terminate.
     */
    protected function jsonError(string $message, int $status = 400): never
    {
        $this->json(['error' => $message, 'code' => $status], $status);
    }

    // ── Flash helpers ─────────────────────────────────────────────────────────

    protected function flashSuccess(string $message): void
    {
        SessionHelper::flash('success', $message);
    }

    protected function flashError(string $message): void
    {
        SessionHelper::flash('error', $message);
    }

    protected function flashWarning(string $message): void
    {
        SessionHelper::flash('warning', $message);
    }

    protected function flashInfo(string $message): void
    {
        SessionHelper::flash('info', $message);
    }

    // ── Input helpers ─────────────────────────────────────────────────────────

    /**
     * Get a trimmed POST value, or a default.
     */
    protected function post(string $key, mixed $default = null): mixed
    {
        return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
    }

    /**
     * Get a trimmed GET value, or a default.
     */
    protected function get(string $key, mixed $default = null): mixed
    {
        return isset($_GET[$key]) ? trim((string) $_GET[$key]) : $default;
    }

    /**
     * Get a typed integer from POST, or null.
     */
    protected function postInt(string $key, ?int $default = null): ?int
    {
        $val = $_POST[$key] ?? null;
        return ($val !== null && is_numeric($val)) ? (int) $val : $default;
    }

    /**
     * Get a typed integer from GET, or null.
     */
    protected function getInt(string $key, ?int $default = null): ?int
    {
        $val = $_GET[$key] ?? null;
        return ($val !== null && is_numeric($val)) ? (int) $val : $default;
    }

    /**
     * Return all POST data with string values trimmed.
     *
     * @return array<string,mixed>
     */
    protected function allPost(): array
    {
        return array_map(
            static fn ($v) => is_string($v) ? trim($v) : $v,
            $_POST
        );
    }

    /**
     * Validate that required POST keys are present and non-empty.
     * Returns an array of missing field names.
     *
     * @param  string[] $fields
     * @return string[]
     */
    protected function requirePost(array $fields): array
    {
        $missing = [];
        foreach ($fields as $field) {
            if (empty($_POST[$field])) {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    // ── Database accessor ─────────────────────────────────────────────────────

    /**
     * Return the shared PDO instance.
     */
    protected function db(): \PDO
    {
        return getDbConnection();
    }

    // ── Abort helpers ─────────────────────────────────────────────────────────

    /**
     * Render an error page and exit.
     */
    protected function abort(int $code, string $message = ''): never
    {
        http_response_code($code);
        $viewFile = BASE_PATH . "/app/Views/errors/{$code}.php";
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo "<h1>{$code}</h1><p>" . htmlspecialchars($message) . "</p>";
        }
        exit;
    }

    /**
     * Assert a condition; abort with 403 if false.
     */
    protected function authorize(bool $condition, string $message = 'Forbidden'): void
    {
        if (!$condition) {
            $this->abort(403, $message);
        }
    }

    /**
     * Assert a record was found; abort with 404 if null/false/empty.
     */
    protected function notFoundUnless(mixed $record): void
    {
        if (empty($record)) {
            $this->abort(404, 'Not Found');
        }
    }

    // ── CAPTCHA / Client helpers ──────────────────────────────────────────────

    protected function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Verify a Cloudflare Turnstile token posted as cf-turnstile-response.
     *
     * Fails CLOSED. Previously this method returned true both when no secret was
     * configured and when the siteverify call could not be completed, so a blank
     * environment variable or a single network hiccup silently disabled bot
     * protection and let automated signups through.
     *
     * Outside production a missing secret still bypasses the check, so local
     * development does not require Turnstile credentials.
     */
    protected function verifyCaptcha(): bool
    {
        $secret = defined('TURNSTILE_SECRET_KEY') ? (string) TURNSTILE_SECRET_KEY : '';

        if ($secret === '') {
            if (defined('APP_ENV') && APP_ENV !== 'production') {
                return true;
            }

            error_log('[BaseController::verifyCaptcha] TURNSTILE_SECRET_KEY is not configured — rejecting request');
            return false;
        }

        $token = (string) $this->post('cf-turnstile-response', '');
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        $payload = http_build_query([
            'secret'   => $secret,
            'response' => $token,
            'remoteip' => $this->getClientIp(),
            'idempotency_key' => bin2hex(random_bytes(16)),
        ]);

        // One retry to absorb a transient blip; a persistent outage still fails.
        $response = false;
        for ($attempt = 1; $attempt <= 2 && $response === false; $attempt++) {
            $response = $this->postToTurnstile($payload);
            if ($response === false && $attempt === 1) {
                usleep(300_000);
            }
        }

        if ($response === false) {
            error_log('[BaseController::verifyCaptcha] Turnstile API unreachable — rejecting request (fail closed)');
            return false;
        }

        $data = json_decode($response, true);

        if (!is_array($data) || empty($data['success'])) {
            $codes = is_array($data['error-codes'] ?? null) ? implode(',', $data['error-codes']) : 'none';
            error_log("[BaseController::verifyCaptcha] Turnstile rejected token (error-codes: {$codes})");
            return false;
        }

        // Confirm the challenge was solved on our own site, not replayed from a
        // widget hosted elsewhere.
        $expectedHost = parse_url(defined('APP_URL') ? APP_URL : '', PHP_URL_HOST);
        $returnedHost = isset($data['hostname']) ? strtolower((string) $data['hostname']) : '';

        if ($expectedHost && $returnedHost !== '') {
            $expectedHost = strtolower($expectedHost);
            if ($returnedHost !== $expectedHost && $returnedHost !== 'www.' . $expectedHost) {
                error_log("[BaseController::verifyCaptcha] Hostname mismatch: got '{$returnedHost}', expected '{$expectedHost}'");
                return false;
            }
        }

        return true;
    }

    /**
     * POST the siteverify payload, preferring cURL and falling back to a stream.
     *
     * @return string|false Raw response body, or false when unreachable
     */
    private function postToTurnstile(string $payload): string|false
    {
        $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            ]);

            $body   = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error  = curl_error($ch);
            curl_close($ch);

            if (is_string($body) && $status === 200) {
                return $body;
            }

            if ($error !== '') {
                error_log("[BaseController::verifyCaptcha] cURL error: {$error}");
            }

            return false;
        }

        return @file_get_contents($url, false, stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content'       => $payload,
            'timeout'       => 10,
            'ignore_errors' => true,
        ]]));
    }
}
