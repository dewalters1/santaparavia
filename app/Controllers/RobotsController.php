<?php

/**
 * app/Controllers/RobotsController.php
 *
 * Serves a dynamic robots.txt that references the sitemap and
 * disallows crawling of auth-required and admin sections.
 * Accessible at /robots.txt
 */

declare(strict_types=1);

namespace App\Controllers;

class RobotsController extends BaseController
{
    public function index(array $params = []): void
    {
        $sitemapUrl = rtrim(\APP_URL, '/') . '/sitemap.xml';

        $body = <<<ROBOTS
        User-agent: *
        Disallow: /admin/
        Disallow: /api/
        Disallow: /dashboard
        Disallow: /profile
        Disallow: /game/
        Disallow: /friends/
        Disallow: /invitations
        Disallow: /invite/
        Disallow: /login/mfa
        Disallow: /verify-email/
        Disallow: /password-reset/
        Disallow: /resend-verification
        Allow: /

        Sitemap: {$sitemapUrl}
        ROBOTS;

        // Strip the leading indentation added by the heredoc indent
        $body = preg_replace('/^        /m', '', $body);

        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Cache-Control: public, max-age=86400');
        }

        echo $body;
        exit;
    }
}
