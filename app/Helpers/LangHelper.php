<?php

/**
 * app/Helpers/LangHelper.php
 *
 * Lightweight i18n helper.
 *
 * Usage in views / controllers:
 *   <?= __('nav.dashboard') ?>
 *   <?= __('auth.login.title') ?>
 *   <?= __('dashboard.active_games_limit', ['max' => 5]) ?>
 *
 * Locale resolution order:
 *   1. Session value  $_SESSION['locale']
 *   2. Browser Accept-Language header (first matching supported locale)
 *   3. Default: 'en'
 *
 * Supported locales: en, es, fr, de, it
 */

declare(strict_types=1);

namespace App\Helpers;

class LangHelper
{
    public const SUPPORTED = ['en', 'es', 'fr', 'de', 'it'];
    public const DEFAULT    = 'en';

    public const LABELS = [
        'en' => 'English',
        'es' => 'Español',
        'fr' => 'Français',
        'de' => 'Deutsch',
        'it' => 'Italiano',
    ];

    public const FLAGS = [
        'en' => '🇬🇧',
        'es' => '🇪🇸',
        'fr' => '🇫🇷',
        'de' => '🇩🇪',
        'it' => '🇮🇹',
    ];

    /** @var array<string,string>|null Loaded translation strings */
    private static ?array $strings = null;

    /** @var string Currently active locale */
    private static string $locale = self::DEFAULT;

    // ── Locale management ─────────────────────────────────────────────────────

    /**
     * Boot the helper: resolve the active locale and load its strings.
     * Called once from public/index.php after session start.
     */
    public static function boot(): void
    {
        self::$locale  = self::resolve();
        self::$strings = self::load(self::$locale);
    }

    /**
     * Set a new locale, persist it to session, and reload strings.
     */
    public static function setLocale(string $locale): void
    {
        $locale = self::sanitise($locale);
        $_SESSION['locale'] = $locale;
        self::$locale       = $locale;
        self::$strings      = self::load($locale);
    }

    /** Return the currently active locale code (e.g. 'en'). */
    public static function getLocale(): string
    {
        return self::$locale;
    }

    // ── Translation ───────────────────────────────────────────────────────────

    /**
     * Translate a dot-notation key, with optional :placeholder substitution.
     *
     * Falls back to the English string, then to the raw key.
     *
     * @param string               $key          e.g. 'nav.dashboard'
     * @param array<string,scalar> $replacements e.g. ['max' => 5]
     */
    public static function translate(string $key, array $replacements = []): string
    {
        // Ensure strings are loaded (in case boot() was not called)
        if (self::$strings === null) {
            self::$strings = self::load(self::$locale);
        }

        $str = self::$strings[$key] ?? null;

        // Fallback to English if current locale is missing the key
        if ($str === null && self::$locale !== self::DEFAULT) {
            $en  = self::load(self::DEFAULT);
            $str = $en[$key] ?? null;
        }

        // Last resort: return the key itself
        if ($str === null) {
            return $key;
        }

        // Apply :placeholder substitutions
        foreach ($replacements as $k => $v) {
            $str = str_replace(':' . $k, (string) $v, $str);
        }

        return $str;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private static function resolve(): string
    {
        // 1. Session
        if (!empty($_SESSION['locale'])) {
            return self::sanitise($_SESSION['locale']);
        }

        // 2. Accept-Language header
        $header = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        foreach (explode(',', $header) as $part) {
            $code = strtolower(trim(explode(';', $part)[0]));
            // Try full code (e.g. 'fr-CA' → 'fr')
            $short = substr($code, 0, 2);
            if (in_array($short, self::SUPPORTED, true)) {
                return $short;
            }
        }

        return self::DEFAULT;
    }

    private static function sanitise(string $locale): string
    {
        $locale = strtolower(preg_replace('/[^a-zA-Z]/', '', $locale));
        return in_array($locale, self::SUPPORTED, true) ? $locale : self::DEFAULT;
    }

    private static function load(string $locale): array
    {
        $file = BASE_PATH . '/app/Lang/' . $locale . '.php';
        if (file_exists($file)) {
            $strings = require $file;
            if (is_array($strings)) {
                return $strings;
            }
        }
        return [];
    }
}
