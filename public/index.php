<?php

/**
 * public/index.php
 *
 * Front controller – single entry point for all HTTP requests.
 * Responsibilities:
 *   1. Load environment variables from .env
 *   2. Bootstrap app config and autoloader
 *   3. Start the secure session
 *   4. Dispatch the request through the Router
 */

declare(strict_types=1);

// ── 1. Resolve project root ───────────────────────────────────────────────────
define('BASE_PATH', dirname(__DIR__));

// ── 1b. Capture ALL PHP errors to our own log file ───────────────────────────
$_SP_LOG = BASE_PATH . '/logs/sp_errors.log';
@mkdir(BASE_PATH . '/logs', 0750, true);
ini_set('log_errors', '1');
ini_set('error_log', $_SP_LOG);
error_reporting(E_ALL);
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) use ($_SP_LOG): bool {
    $msg = date('[Y-m-d H:i:s]') . " [PHP Error $errno] $errstr in $errfile:$errline\n";
    @file_put_contents($_SP_LOG, $msg, FILE_APPEND);
    return false; // let PHP continue with default handling too
});
register_shutdown_function(function () use ($_SP_LOG): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $msg = date('[Y-m-d H:i:s]') . " [PHP Fatal {$e['type']}] {$e['message']} in {$e['file']}:{$e['line']}\n";
        @file_put_contents($_SP_LOG, $msg, FILE_APPEND);
    }
});

// ── 2. Load .env  ─────────────────────────────────────────────────────────────
require_once BASE_PATH . '/app/bootstrap_env.php';

// ── 3. App config & constants ─────────────────────────────────────────────────
require_once BASE_PATH . '/app/config/app.php';
require_once BASE_PATH . '/app/config/database.php';

// ── 4. Simple PSR-4-style autoloader ─────────────────────────────────────────
spl_autoload_register(function (string $class): void {
    // Namespace prefix → directory map
    $prefixes = [
        'App\\Controllers\\'  => BASE_PATH . '/app/Controllers/',
        'App\\Models\\'       => BASE_PATH . '/app/Models/',
        'App\\Services\\'     => BASE_PATH . '/app/Services/',
        'App\\Middleware\\'   => BASE_PATH . '/app/Middleware/',
        'App\\Helpers\\'      => BASE_PATH . '/app/Helpers/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        if (str_starts_with($class, $prefix)) {
            $relative = substr($class, strlen($prefix));
            $file     = $baseDir . str_replace('\\', '/', $relative) . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
            return;
        }
    }
});

// ── 5. Secure session bootstrap ───────────────────────────────────────────────
require_once BASE_PATH . '/app/Helpers/SessionHelper.php';
require_once BASE_PATH . '/app/Helpers/ViewHelper.php';
\App\Helpers\SessionHelper::start();

// ── 5b. PHPMailer (vendored, no Composer required) ────────────────────────────
require_once BASE_PATH . '/vendor/phpmailer/phpmailer/src/PHPMailerAutoload.php';

// ── 6. Security headers ───────────────────────────────────────────────────────
$cspNonce = base64_encode(random_bytes(16));
define('CSP_NONCE', $cspNonce);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' 'nonce-{$cspNonce}' "
    .     "'sha256-/gljJ2sjZJRxW2V68Y026gs8yCaxXFTugocRFlAwZWQ=' "
    .     "https://cdnjs.cloudflare.com https://img1.wsimg.com https://challenges.cloudflare.com; "
    . "script-src-elem 'self' 'nonce-{$cspNonce}' "
    .     "'sha256-/gljJ2sjZJRxW2V68Y026gs8yCaxXFTugocRFlAwZWQ=' "
    .     "https://cdnjs.cloudflare.com https://img1.wsimg.com https://challenges.cloudflare.com; "
    . "script-src-attr 'unsafe-inline'; "
    . "style-src 'self' 'unsafe-inline' 'nonce-{$cspNonce}' https://fonts.googleapis.com; "
    . "font-src 'self' https://fonts.gstatic.com; "
    . "img-src 'self' data:; "
    . "frame-src https://challenges.cloudflare.com; "
    . "connect-src 'self' https://csp.secureserver.net https://challenges.cloudflare.com;");
if (APP_ENV === 'production') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// ── 6b. Global exception handler — returns JSON for AJAX/POST requests ───────
set_exception_handler(function (Throwable $e): void {
    // Log to our file AND PHP's error_log
    $msg = date('[Y-m-d H:i:s]') . sprintf(
        " [SP Exception] %s: %s in %s:%d\nTrace: %s\n",
        get_class($e), $e->getMessage(), $e->getFile(), $e->getLine(),
        $e->getTraceAsString()
    );
    @file_put_contents(BASE_PATH . '/logs/sp_errors.log', $msg, FILE_APPEND);
    error_log('[SP Exception] ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine());

    $isJsonRequest = (
        ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' &&
        (str_contains($_SERVER['REQUEST_URI'] ?? '', '/turn') ||
         str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') ||
         !empty($_SERVER['HTTP_X_CSRF_TOKEN']))
    );
    if ($isJsonRequest) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        $msg = APP_ENV === 'production'
            ? 'A server error occurred. Please try again.'
            : get_class($e) . ': ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine();
        echo json_encode(['error' => $msg]);
    } else {
        http_response_code(500);
        $msg = APP_ENV === 'production'
            ? 'A server error occurred.'
            : htmlspecialchars(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        echo '<!DOCTYPE html><html><body><h1>Server Error</h1><p>' . $msg . '</p></body></html>';
    }
    exit;
});

// ── 7. Route & dispatch ───────────────────────────────────────────────────────
require_once BASE_PATH . '/app/Router.php';

$router = new \App\Router();

// ── Auth routes ───────────────────────────────────────────────────────────────
$router->add('GET',       '/',                        'HomeController',       'index');
$router->add('GET',       '/sitemap.xml',             'SitemapController',    'index');
$router->add('GET',       '/robots.txt',              'RobotsController',     'index');
$router->add('GET',       '/how-to-play',             'HowToPlayController',  'index');
$router->add('GET',       '/register',                'AuthController',       'registerForm');
$router->add('POST',      '/register',                'AuthController',       'register');
$router->add('GET',       '/login',                   'AuthController',       'loginForm');
$router->add('POST',      '/login',                   'AuthController',       'login');
$router->add('GET',       '/login/mfa',               'AuthController',       'mfaForm');
$router->add('POST',      '/login/mfa',               'AuthController',       'mfa');
$router->add('GET',       '/logout',                  'AuthController',       'logout');
$router->add('GET',       '/verify-email/{token}',    'AuthController',       'verifyEmail');
$router->add('GET',       '/resend-verification',      'AuthController',       'resendVerificationForm');
$router->add('POST',      '/resend-verification',      'AuthController',       'resendVerification');
$router->add('GET',       '/password-reset',          'AuthController',       'passwordResetForm');
$router->add('POST',      '/password-reset',          'AuthController',       'passwordReset');
$router->add('GET',       '/password-reset/{token}',  'AuthController',       'passwordResetNewForm');
$router->add('POST',      '/password-reset/{token}',  'AuthController',       'passwordResetNew');

// ── Dashboard ─────────────────────────────────────────────────────────────────
$router->add('GET',       '/dashboard',               'DashboardController',  'index');

// ── Profile ───────────────────────────────────────────────────────────────────
$router->add('GET',       '/profile',                            'ProfileController',    'show');
$router->add('POST',      '/profile/edit',                       'ProfileController',    'edit');
$router->add('POST',      '/profile/vacation',                   'ProfileController',    'toggleVacation');
$router->add('GET',       '/profile/mfa/setup',                  'ProfileController',    'mfaSetup');
$router->add('POST',      '/profile/mfa/setup/verify',           'ProfileController',    'mfaSetupVerify');
$router->add('GET',       '/profile/mfa/backup-codes',           'ProfileController',    'mfaBackupCodes');
$router->add('POST',      '/profile/mfa/backup-codes/regenerate','ProfileController',    'mfaRegenerateBackupCodes');
$router->add('GET',       '/profile/mfa/disable',                'ProfileController',    'mfaDisableForm');
$router->add('POST',      '/profile/mfa/disable',                'ProfileController',    'mfaDisable');

// ── Game ──────────────────────────────────────────────────────────────────────
$router->add('GET',       '/game/new',                'GameController',       'createForm');
$router->add('POST',      '/game/new',                'GameController',       'create');
$router->add('GET',       '/game/{id}',               'GameController',       'show');
$router->add('POST',      '/game/{id}/turn',          'GameController',       'submitTurn');
$router->add('POST',      '/game/{id}/leave',         'GameController',       'leaveGame');
$router->add('GET',       '/game/{id}/history',       'GameController',       'history');

// ── Friends ───────────────────────────────────────────────────────────────────
$router->add('GET',       '/friends',                 'FriendController',     'index');
$router->add('GET',       '/friends/find',            'FriendController',     'find');
$router->add('POST',      '/friends/request',         'FriendController',     'sendRequest');
$router->add('POST',      '/friends/{id}/accept',     'FriendController',     'accept');
$router->add('POST',      '/friends/{id}/decline',    'FriendController',     'decline');
$router->add('POST',      '/friends/{id}/remove',     'FriendController',     'remove');
$router->add('POST',      '/friends/{id}/block',      'FriendController',     'block');

// ── Invitations ───────────────────────────────────────────────────────────────
$router->add('GET',       '/invitations',             'InviteController',     'form');
$router->add('POST',      '/invite/send',             'InviteController',     'send');
$router->add('GET',       '/invite/{token}',          'InviteController',     'accept');

$router->add('GET',       '/support',                 'SupportController',    'form');
$router->add('POST',      '/support/submit',          'SupportController',    'submit');

// ── Admin ─────────────────────────────────────────────────────────────────────
$router->add('GET',       '/admin',                                    'AdminController',      'dashboard');
$router->add('GET',       '/admin/users',                              'AdminController',      'users');
$router->add('GET',       '/admin/users/{id}/edit',                    'AdminController',      'userEdit');
$router->add('POST',      '/admin/users/{id}/update',                  'AdminController',      'userUpdate');
$router->add('POST',      '/admin/users/{id}/delete',                  'AdminController',      'userDelete');
$router->add('GET',       '/admin/settings',                           'AdminController',      'settingsForm');
$router->add('POST',      '/admin/settings',                           'AdminController',      'settingsUpdate');
$router->add('GET',       '/admin/maintenance',                        'AdminController',      'maintenance');
$router->add('POST',      '/admin/maintenance/game/{id}/repair',       'AdminController',      'repairGame');
$router->add('POST',      '/admin/maintenance/delete-old-games',       'AdminController',      'deleteOldGames');
$router->add('GET',       '/admin/audit-log',                          'AdminController',      'auditLog');
$router->add('GET',       '/admin/email-queue',                        'AdminController',      'emailQueue');
$router->add('POST',      '/admin/email-queue/{id}/retry',             'AdminController',      'emailRetry');
$router->add('POST',      '/admin/email-queue/{id}/delete',            'AdminController',      'emailDelete');

$router->add('GET',       '/admin/known-issues',                       'AdminController',      'knownIssues');
$router->add('GET',       '/admin/known-issues/new',                   'AdminController',      'knownIssueNew');
$router->add('POST',      '/admin/known-issues/create',                'AdminController',      'knownIssueCreate');
$router->add('GET',       '/admin/known-issues/{id}/edit',             'AdminController',      'knownIssueEdit');
$router->add('POST',      '/admin/known-issues/{id}/update',           'AdminController',      'knownIssueUpdate');
$router->add('POST',      '/admin/known-issues/{id}/delete',           'AdminController',      'knownIssueDelete');

// ── API (JSON) ────────────────────────────────────────────────────────────────
$router->add('GET', '/api/users/search', 'ApiController', 'searchUsers', ['auth']);
$router->add('GET', '/api/admin/stats', 'ApiController', 'adminStats', ['admin']);
/** Future routes to add **/
//$router->add('GET',       '/api/game/{id}/state',     'ApiController',        'gameState');
//$router->add('POST',      '/api/game/{id}/preview',   'ApiController',        'turnPreview');
//$router->add('GET',       '/api/notifications',       'ApiController',        'notifications');

// ── Debug log viewer (admin only, remove after debugging) ────────────────────
$router->add('GET', '/admin/sp-error-log', 'AdminController', 'spErrorLog');
$router->add('GET', '/admin/sp-qr-test',   'AdminController', 'spQrTest');

// ── Dispatch ──────────────────────────────────────────────────────────────────
$router->dispatch(
    $_SERVER['REQUEST_METHOD'],
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)
);
