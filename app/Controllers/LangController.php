<?php

/**
 * app/Controllers/LangController.php
 *
 * Handles GET /lang/{locale} — stores the chosen locale in session and
 * redirects back to the referring page (or home).
 *
 * This controller is intentionally minimal: it is not in the AuthMiddleware
 * chain so guests can switch language on the landing / auth pages too.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\LangHelper;

class LangController extends BaseController
{
    public function switch(array $params = []): void
    {
        $locale = $params['locale'] ?? '';
        LangHelper::setLocale($locale);   // sanitises internally

        // Redirect back to the referring page, or home
        $referer = $_SERVER['HTTP_REFERER'] ?? '/';

        // Safety: only redirect to paths on the same origin
        $parsed = parse_url($referer);
        $path   = $parsed['path'] ?? '/';

        $this->redirect($path);
    }
}
