<?php

/**
 * app/bootstrap_env.php
 *
 * Loads environment variables from the .env file at the project root.
 * Must be required BEFORE app/config/app.php or app/config/database.php.
 *
 * Safe to call multiple times — skips loading if already done.
 */

if (defined('ENV_LOADED')) {
    return;
}

$envFile = BASE_PATH . '/.env';

if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);

        // Skip blank lines and comments
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key   = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            
            // Only set if not already defined in the environment
            if (!array_key_exists($key, $_ENV) && !array_key_exists($key, $_SERVER)) {
                $_ENV[$key]    = $value;
                $_SERVER[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
    }
}

//error_log("ENV: ".json_encode($_ENV));

define('ENV_LOADED', true);
