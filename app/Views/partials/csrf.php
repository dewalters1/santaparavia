<?php
/**
 * app/Views/partials/csrf.php
 *
 * Renders the hidden CSRF token field.
 * Include inside every <form> that submits via POST.
 *
 * Usage: <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
 */
echo \App\Middleware\CsrfMiddleware::field();
