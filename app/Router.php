<?php

/**
 * app/Router.php
 *
 * Lightweight front-controller router.
 *
 * Features:
 *  - Named {param} placeholders in URL patterns
 *  - Per-route middleware stacks (auth, admin, csrf, rate-limit)
 *  - JSON responses for /api/* routes when dispatch fails
 *  - 404 / 405 handling
 */

declare(strict_types=1);

namespace App;

use App\Middleware\AuthMiddleware;
use App\Middleware\AdminMiddleware;
use App\Middleware\CsrfMiddleware;

class Router
{
    /** @var array<int, array{method:string, pattern:string, controller:string, action:string, middleware:string[]}> */
    private array $routes = [];

    // ── Route registration ────────────────────────────────────────────────────

    /**
     * Register a route.
     *
     * @param string   $method      HTTP verb (GET, POST, …)
     * @param string   $pattern     URL pattern, e.g. '/game/{id}/turn'
     * @param string   $controller  Short controller name, e.g. 'GameController'
     * @param string   $action      Method name on the controller
     * @param string[] $middleware  Middleware keys: 'auth', 'admin', 'csrf'
     */
    public function add(
        string $method,
        string $pattern,
        string $controller,
        string $action,
        array  $middleware = []
    ): void {
        $this->routes[] = [
            'method'     => strtoupper($method),
            'pattern'    => $pattern,
            'controller' => $controller,
            'action'     => $action,
            'middleware' => $middleware,
        ];
    }

    // ── Dispatch ──────────────────────────────────────────────────────────────

    /**
     * Match the incoming request and invoke the appropriate controller action.
     *
     * Auto-infers middleware from controller name / HTTP method:
     *  - AdminController  → ['admin']          (admin implies auth)
     *  - AuthController   → no auth guard
     *  - Everything else  → ['auth']
     *  - POST/PUT/DELETE  → ['csrf'] appended
     */
    public function dispatch(string $method, string $uri): void
    {
        $method = strtoupper($method);

        // Strip query string and normalise trailing slash
        $uri = strtok($uri, '?') ?: '/';
        $uri = '/' . trim($uri, '/');
        if ($uri === '') {
            $uri = '/';
        }

        $matchedPatterns = [];

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                // Track that the path exists but method differs (for 405)
                if ($this->matchPattern($route['pattern'], $uri) !== null) {
                    $matchedPatterns[] = $route['method'];
                }
                continue;
            }

            $params = $this->matchPattern($route['pattern'], $uri);
            if ($params === null) {
                continue;
            }

            // ── Infer middleware ──────────────────────────────────────────────
            $middleware = $route['middleware'];

            if (empty($middleware)) {
                if (str_starts_with($route['controller'], 'Admin')) {
                    $middleware[] = 'admin';
                } elseif (!in_array($route['controller'], ['AuthController', 'HomeController', 'HowToPlayController', 'SupportController', 'SitemapController', 'RobotsController'], true)
                       && !($route['controller'] === 'InviteController' && $route['action'] === 'accept')) {
                    $middleware[] = 'auth';
                }
            }

            if (in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'], true)
                && !str_starts_with($uri, '/api/')
            ) {
                $middleware[] = 'csrf';
            }

            // ── Run middleware ────────────────────────────────────────────────
            $this->runMiddleware($middleware);

            // ── Resolve controller ────────────────────────────────────────────
            $controllerClass = 'App\\Controllers\\' . $route['controller'];

            if (!class_exists($controllerClass)) {
                $this->abort(500, "Controller [{$controllerClass}] not found.");
                return;
            }

            $controller = new $controllerClass();
            $action     = $route['action'];

            if (!method_exists($controller, $action)) {
                $this->abort(500, "Action [{$action}] not found on [{$controllerClass}].");
                return;
            }

            // ── Invoke ────────────────────────────────────────────────────────
            $controller->$action($params);
            return;
        }

        // ── No match ──────────────────────────────────────────────────────────
        if (!empty($matchedPatterns)) {
            // Path matched but not the method
            header('Allow: ' . implode(', ', array_unique($matchedPatterns)));
            $this->abort(405, 'Method Not Allowed');
        } else {
            $this->abort(404, 'Page Not Found');
        }
    }

    // ── Pattern matching ──────────────────────────────────────────────────────

    /**
     * Match a URI against a route pattern.
     *
     * Returns an associative array of extracted parameters on success,
     * or null on no match.
     *
     * @return array<string,string>|null
     */
    private function matchPattern(string $pattern, string $uri): ?array
    {
        // Convert '{param}' placeholders to named capture groups
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#u';

        if (preg_match($regex, $uri, $matches) !== 1) {
            return null;
        }

        // Return only named captures (remove numeric keys)
        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = $value;
            }
        }

        return $params;
    }

    // ── Middleware runner ─────────────────────────────────────────────────────

    /**
     * Run each middleware in order. Middleware may redirect and exit.
     *
     * @param string[] $middleware
     */
    private function runMiddleware(array $middleware): void
    {
        foreach (array_unique($middleware) as $key) {
            match ($key) {
                'auth'  => AuthMiddleware::handle(),
                'admin' => AdminMiddleware::handle(),
                'csrf'  => CsrfMiddleware::verify(),
                default => null,
            };
        }
    }

    // ── Error responses ───────────────────────────────────────────────────────

    /**
     * Send an HTTP error response.
     * API routes receive JSON; all others get an HTML page.
     */
    private function abort(int $code, string $message): void
    {
        http_response_code($code);

        $uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?') ?: '/';

        if (str_starts_with($uri, '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $message, 'code' => $code]);
            exit;
        }

        // Attempt to render an error view; fall back to plain HTML
        $viewFile = BASE_PATH . "/app/Views/errors/{$code}.php";
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo "<!DOCTYPE html><html><head><title>{$code} {$message}</title></head>"
               . "<body><h1>{$code} – {$message}</h1>"
               . "<p><a href=\"/\">Return to home</a></p></body></html>";
        }

        exit;
    }
}
