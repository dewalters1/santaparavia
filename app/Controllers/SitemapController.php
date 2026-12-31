<?php

/**
 * app/Controllers/SitemapController.php
 *
 * Serves a dynamic XML sitemap for public, crawlable pages.
 * Accessible at /sitemap.xml
 *
 * Included URLs:
 *   - Static public pages (home, how-to-play, register, login, support)
 *
 * Excluded:
 *   - Auth-required pages (dashboard, profile, game, friends, etc.)
 *   - Admin pages
 *   - API endpoints
 *   - Dynamic token/ID routes (verify-email, password-reset/{token}, etc.)
 */

declare(strict_types=1);

namespace App\Controllers;

class SitemapController extends BaseController
{
    /**
     * Output the sitemap XML and exit.
     * We bypass the normal render() pipeline and write directly to output
     * so no HTML layout wrapper is applied.
     */
    public function index(array $params = []): void
    {
        $base = rtrim(\APP_URL, '/');

        // ── Static public pages ───────────────────────────────────────────────
        // Each entry: [ loc, changefreq, priority ]
        // lastmod is today's date — update priority/changefreq to match actual
        // edit cadence once the site is live and content has settled.
        $urls = [
            ['/',           'weekly',  '1.0'],
            ['/how-to-play','monthly', '0.8'],
            ['/register',   'monthly', '0.7'],
            ['/login',      'monthly', '0.5'],
            ['/support',    'monthly', '0.5'],
        ];

        $today = date('Y-m-d');

        // Build XML using DOM so attribute/entity escaping is handled correctly
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $urlset = $dom->createElement('urlset');
        $urlset->setAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $dom->appendChild($urlset);

        foreach ($urls as [$path, $changefreq, $priority]) {
            $urlEl = $dom->createElement('url');

            $loc = $dom->createElement('loc', $base . $path);
            $urlEl->appendChild($loc);

            $lastmod = $dom->createElement('lastmod', $today);
            $urlEl->appendChild($lastmod);

            $cf = $dom->createElement('changefreq', $changefreq);
            $urlEl->appendChild($cf);

            $pri = $dom->createElement('priority', $priority);
            $urlEl->appendChild($pri);

            $urlset->appendChild($urlEl);
        }

        $xml = $dom->saveXML();

        // Send XML response — bypass any output buffering started by the router
        if (!headers_sent()) {
            header('Content-Type: application/xml; charset=UTF-8');
            header('X-Robots-Tag: noindex'); // sitemap itself doesn't need indexing
            // Cache for 24 hours at the CDN/proxy level
            header('Cache-Control: public, max-age=86400');
        }

        echo $xml;
        exit;
    }
}
