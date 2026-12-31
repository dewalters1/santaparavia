<?php

/**
 * app/Controllers/HomeController.php
 *
 * Public-facing landing page (shown to unauthenticated visitors).
 * Authenticated users are redirected straight to /dashboard.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;

class HomeController extends BaseController
{
    public function index(array $params = []): void
    {
        if (SessionHelper::isAuthenticated()) {
            $this->redirect('/dashboard');
        }

        $this->render('home', ['title' => 'Welcome'], 'auth');
    }
}
