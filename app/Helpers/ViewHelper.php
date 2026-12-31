<?php

/**
 * app/Helpers/ViewHelper.php
 *
 * Static utility functions available to all view templates.
 *
 * Usage in views:
 *   <?= h($userInput) ?>
 *   <?= asset('css/app.css') ?>
 *   <?= url('/dashboard') ?>
 */

declare(strict_types=1);

namespace App\Helpers {

class ViewHelper
{
    // ── Output escaping ───────────────────────────────────────────────────────

    /**
     * HTML-escape a value for safe output.
     * Accepts null (returns empty string) and numeric types.
     */
    public static function escape(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // ── URL helpers ───────────────────────────────────────────────────────────

    /**
     * Build an absolute URL from a path.
     */
    public static function url(string $path = '/'): string
    {
        return rtrim(APP_URL, '/') . '/' . ltrim($path, '/');
    }

    /**
     * Return an absolute URL for a public asset (CSS, JS, image).
     * Appends a file-modification timestamp as a cache-buster.
     */
    public static function asset(string $path): string
    {
        $fullPath = BASE_PATH . '/public/' . ltrim($path, '/');
        $version  = file_exists($fullPath) ? filemtime($fullPath) : time();
        return self::url($path) . '?v=' . $version;
    }

    // ── Active nav helper ─────────────────────────────────────────────────────

    /**
     * Return 'active' (CSS class) if the current URI starts with $prefix.
     */
    public static function activeIf(string $prefix): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        return str_starts_with($uri, $prefix) ? 'active' : '';
    }

    // ── Pagination ────────────────────────────────────────────────────────────

    /**
     * Generate a simple pagination data structure.
     *
     * @return array{currentPage:int, perPage:int, totalItems:int, totalPages:int,
     *               offset:int, hasPrev:bool, hasNext:bool}
     */
    public static function paginate(int $totalItems, int $perPage = 25): array
    {
        $currentPage = max(1, (int) ($_GET['page'] ?? 1));
        $totalPages  = max(1, (int) ceil($totalItems / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset      = ($currentPage - 1) * $perPage;

        return [
            'currentPage' => $currentPage,
            'perPage'     => $perPage,
            'totalItems'  => $totalItems,
            'totalPages'  => $totalPages,
            'offset'      => $offset,
            'hasPrev'     => $currentPage > 1,
            'hasNext'     => $currentPage < $totalPages,
        ];
    }

    // ── Date / time ───────────────────────────────────────────────────────────

    /**
     * Return an ISO-8601 UTC string for a timestamp (used in datetime attributes).
     */
    public static function utcIso(?string $timestamp): string
    {
        if ($timestamp === null || $timestamp === '') {
            return '';
        }
        try {
            $dt = new \DateTimeImmutable($timestamp, new \DateTimeZone('UTC'));
            return $dt->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Format a UTC timestamp for display as a <time> element.
     *
     * The server renders a human-readable UTC fallback inside the tag.
     * Client-side JS (app.js) upgrades every <time data-local> to the
     * visitor's local timezone automatically — no page reload needed.
     */
    public static function formatDate(?string $timestamp, string $format = 'M j, Y H:i'): string
    {
        if ($timestamp === null || $timestamp === '') {
            return '—';
        }
        $iso = self::utcIso($timestamp);
        if ($iso === '') {
            return '—';
        }
        try {
            $dt      = new \DateTimeImmutable($timestamp, new \DateTimeZone('UTC'));
            $display = $dt->format($format) . ' UTC';
        } catch (\Throwable) {
            return '—';
        }
        return '<time datetime="' . $iso . '" data-local="datetime">'
             . htmlspecialchars($display, ENT_QUOTES, 'UTF-8')
             . '</time>';
    }

    /**
     * Return a human-readable "time ago" string inside a <time> element.
     *
     * The relative label is computed server-side as fallback.
     * Client-side JS recomputes it in the visitor's local timezone.
     */
    public static function timeAgo(?string $timestamp): string
    {
        if ($timestamp === null || $timestamp === '') {
            return '—';
        }

        $iso = self::utcIso($timestamp);
        if ($iso === '') {
            return '—';
        }

        try {
            $dt   = new \DateTimeImmutable($timestamp, new \DateTimeZone('UTC'));
            $diff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->getTimestamp()
                  - $dt->getTimestamp();
        } catch (\Throwable) {
            return '—';
        }

        $relative = match (true) {
            $diff < 60      => 'just now',
            $diff < 3600    => floor($diff / 60) . ' minutes ago',
            $diff < 86400   => floor($diff / 3600) . ' hours ago',
            $diff < 604800  => floor($diff / 86400) . ' days ago',
            default         => $dt->format('M j, Y') . ' UTC',
        };

        return '<time datetime="' . $iso . '" data-local="relative" title="' . $iso . '">'
             . htmlspecialchars($relative, ENT_QUOTES, 'UTF-8')
             . '</time>';
    }

    // ── Number formatting ─────────────────────────────────────────────────────

    /**
     * Format a number with thousands separator (e.g. 1,234,567).
     */
    public static function number(int|float $value, int $decimals = 0): string
    {
        return number_format($value, $decimals, '.', ',');
    }

    /**
     * Format a florin (currency) amount with coin icon.
     */
    public static function florins(int|float $value): string
    {
        $icon = '<img src="/img/game/florin.webp" alt="fl" height="16"'
              . ' style="vertical-align:middle;margin-left:3px;image-rendering:pixelated">';
        return self::number($value) . ' ƒ' . $icon;
    }

    // ── Title helpers ─────────────────────────────────────────────────────────

    /**
     * Return the noble title string for a given level and sex.
     */
    public static function nobleTitle(int $level, string $sex): string
    {
        $sex    = strtolower($sex);
        $titles = $sex === 'female' ? GAME_TITLES_FEMALE : GAME_TITLES_MALE;
        return $titles[$level] ?? ($sex === 'female' ? 'Lady' : 'Sir');
    }

    // ── Truncation ────────────────────────────────────────────────────────────

    /**
     * Truncate a string to $maxLength chars, appending '…' if truncated.
     */
    public static function truncate(string $text, int $maxLength = 50): string
    {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }
        return mb_substr($text, 0, $maxLength - 1) . '…';
    }
}

} // end namespace App\Helpers

// ── Global aliases ────────────────────────────────────────────────────────────
// These functions must live in the GLOBAL namespace (namespace block closed
// above with the class closing brace). Functions declared inside a namespace
// file are scoped to that namespace — using a separate namespace{} block here
// ensures h(), asset() and url() are truly global and callable from any view.
namespace {
    if (!function_exists('h')) {
        function h(mixed $value): string
        {
            return \App\Helpers\ViewHelper::escape($value);
        }
    }

    if (!function_exists('asset')) {
        function asset(string $path): string
        {
            return \App\Helpers\ViewHelper::asset($path);
        }
    }

    if (!function_exists('url')) {
        function url(string $path = '/'): string
        {
            return \App\Helpers\ViewHelper::url($path);
        }
    }
}
