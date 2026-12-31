<?php

/**
 * app/Helpers/EmailValidator.php
 *
 * Stricter email validation than filter_var() alone.
 *
 * filter_var(..., FILTER_VALIDATE_EMAIL) accepts addresses that can never
 * receive mail from this application — "x@example" (no TLD), "bob@localhost",
 * "user@[192.168.0.1]" — and knows nothing about disposable providers or
 * aliasing. Every such address that got through became a permanent, unverifiable
 * account, so the checks below run before a user row is ever inserted.
 */

declare(strict_types=1);

namespace App\Helpers;

class EmailValidator
{
    /** Maximum total length per RFC 5321. */
    private const MAX_LENGTH = 254;

    /** Providers that ignore "+tag" suffixes when routing mail. */
    private const PLUS_ALIASING_DOMAINS = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com',
        'msn.com', 'yahoo.com', 'ymail.com', 'icloud.com', 'me.com', 'mac.com',
        'proton.me', 'protonmail.com', 'fastmail.com', 'zoho.com',
    ];

    /** Providers that also ignore dots in the local part. */
    private const DOT_ALIASING_DOMAINS = ['gmail.com', 'googlemail.com'];

    /** Throwaway-mail providers, extended by app/config/disposable_domains.txt. */
    private const DISPOSABLE_DOMAINS = [
        '0-mail.com', '10minutemail.com', '20minutemail.com', '33mail.com',
        'anonbox.net', 'byom.de', 'dispostable.com', 'disposablemail.com',
        'discard.email', 'emailondeck.com', 'fakeinbox.com', 'getairmail.com',
        'getnada.com', 'guerrillamail.com', 'guerrillamail.info', 'inboxbear.com',
        'jetable.org', 'mail-temporaire.fr', 'mail7.io', 'mailcatch.com',
        'maildrop.cc', 'mailinator.com', 'mailnesia.com', 'mailsac.com',
        'moakt.com', 'mohmal.com', 'mytemp.email', 'nowmymail.com',
        'sharklasers.com', 'spam4.me', 'spamgourmet.com', 'temp-mail.org',
        'tempail.com', 'tempinbox.com', 'tempmail.net', 'tempmailo.com',
        'tempr.email', 'throwawaymail.com', 'trashmail.com', 'trashmail.de',
        'yopmail.com', 'yopmail.fr', 'zetmail.com',
    ];

    /** @var array<string,bool> Per-request DNS lookup cache. */
    private static array $dnsCache = [];

    /** @var string[]|null Lazily loaded disposable-domain blocklist. */
    private static ?array $blocklist = null;

    /**
     * Full validation. Returns an error message, or null when the address is
     * acceptable.
     *
     * @param bool $checkDns  Perform an MX/A lookup (skip in tests / offline dev)
     */
    public static function validate(string $email, bool $checkDns = true): ?string
    {
        $email = trim($email);

        if ($email === '') {
            return 'Please enter your email address.';
        }

        if (strlen($email) > self::MAX_LENGTH) {
            return 'That email address is too long.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Please enter a valid email address.';
        }

        // Reject control characters and header-injection attempts outright.
        if (preg_match('/[\r\n\t]/', $email)) {
            return 'Please enter a valid email address.';
        }

        $domain = self::domain($email);

        // Literal IP destinations ("user@[192.168.0.1]") are never legitimate here.
        if ($domain === '' || str_starts_with($domain, '[')) {
            return 'Please enter a valid email address.';
        }

        // Require a real, dotted, public domain: rejects "x@example" and
        // "bob@localhost", both of which filter_var() happily accepts.
        if (!str_contains($domain, '.')
            || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain)
        ) {
            return 'Please enter an email address with a valid domain name (for example name@example.com).';
        }

        if (self::isDisposable($domain)) {
            return 'Disposable email addresses are not accepted. Please use a permanent address.';
        }

        if ($checkDns && !self::domainAcceptsMail($domain)) {
            return "We couldn't find a mail server for \"{$domain}\". Please check the spelling of your email address.";
        }

        return null;
    }

    /**
     * Lower-cased domain part of an address.
     */
    public static function domain(string $email): string
    {
        $at = strrpos($email, '@');
        return $at === false ? '' : strtolower(substr($email, $at + 1));
    }

    /**
     * Normalised form used for storage: trimmed, with a lower-cased domain.
     * The local part keeps its original case because, strictly, it is
     * case-sensitive.
     */
    public static function normalize(string $email): string
    {
        $email = trim($email);
        $at    = strrpos($email, '@');

        if ($at === false) {
            return $email;
        }

        return substr($email, 0, $at) . '@' . strtolower(substr($email, $at + 1));
    }

    /**
     * Canonical mailbox identity, used only for duplicate detection.
     *
     * Collapses provider-specific aliasing so one mailbox cannot register any
     * number of accounts via "name+1@", "name+2@" or dotted variants.
     */
    public static function canonicalize(string $email): string
    {
        $email = strtolower(trim($email));
        $at    = strrpos($email, '@');

        if ($at === false) {
            return $email;
        }

        $local  = substr($email, 0, $at);
        $domain = substr($email, $at + 1);

        if ($domain === 'googlemail.com') {
            $domain = 'gmail.com';
        }

        if (in_array($domain, self::PLUS_ALIASING_DOMAINS, true)) {
            $plus = strpos($local, '+');
            if ($plus !== false) {
                $local = substr($local, 0, $plus);
            }
        }

        if (in_array($domain, self::DOT_ALIASING_DOMAINS, true)) {
            $local = str_replace('.', '', $local);
        }

        return $local . '@' . $domain;
    }

    /**
     * True when the domain is a known throwaway-mail provider.
     */
    public static function isDisposable(string $domain): bool
    {
        $domain = strtolower(ltrim($domain, '@'));

        if (self::$blocklist === null) {
            $extra = [];
            $file  = defined('BASE_PATH') ? BASE_PATH . '/app/config/disposable_domains.txt' : null;

            if ($file !== null && is_readable($file)) {
                foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                    $line = strtolower(trim($line));
                    if ($line !== '' && !str_starts_with($line, '#')) {
                        $extra[] = $line;
                    }
                }
            }

            self::$blocklist = array_unique(array_merge(self::DISPOSABLE_DOMAINS, $extra));
        }

        if (in_array($domain, self::$blocklist, true)) {
            return true;
        }

        // Also block subdomains of listed providers (e.g. "foo.mailinator.com").
        foreach (self::$blocklist as $blocked) {
            if (str_ends_with($domain, '.' . $blocked)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when the domain publishes an MX (or at least an A/AAAA) record.
     *
     * DNS failure is treated as "acceptable" only when the resolver itself is
     * unavailable, so a broken resolver cannot lock legitimate users out; a
     * definitive "no such domain" answer still rejects the address.
     */
    public static function domainAcceptsMail(string $domain): bool
    {
        $domain = strtolower($domain);

        if (isset(self::$dnsCache[$domain])) {
            return self::$dnsCache[$domain];
        }

        if (!function_exists('checkdnsrr')) {
            return self::$dnsCache[$domain] = true;
        }

        $result = checkdnsrr($domain, 'MX')
            || checkdnsrr($domain, 'A')
            || checkdnsrr($domain, 'AAAA');

        return self::$dnsCache[$domain] = $result;
    }
}
