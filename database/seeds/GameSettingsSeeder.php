<?php

/**
 * GameSettingsSeeder
 *
 * Inserts the singleton game_settings row (id=1) with default values.
 * Run once after the initial schema migration.
 *
 * Usage:
 *   php database/seeds/GameSettingsSeeder.php
 */

require_once __DIR__ . '/../../app/config/database.php';

function seedGameSettings(PDO $pdo): void
{
    $sql = "
        INSERT INTO `game_settings` (
            `id`,
            `max_active_games_per_player`,
            `days_before_turn_start_timeout`,
            `days_to_complete_turn_timeout`,
            `min_human_players`,
            `abandon_warn_threshold`,
            `abandon_penalty_threshold`,
            `abandon_penalty_days`,
            `abandon_penalty_max_active`,
            `abandon_penalty_max_create`,
            `notify_admin_on_register`
        ) VALUES (
            1,   -- id (singleton)
            5,   -- max_active_games_per_player
            7,   -- days_before_turn_start_timeout
            3,   -- days_to_complete_turn_timeout
            1,   -- min_human_players
            2,   -- abandon_warn_threshold
            3,   -- abandon_penalty_threshold
            30,  -- abandon_penalty_days
            2,   -- abandon_penalty_max_active
            1,   -- abandon_penalty_max_create
            1    -- notify_admin_on_register
        )
        ON DUPLICATE KEY UPDATE
            `max_active_games_per_player`    = VALUES(`max_active_games_per_player`),
            `days_before_turn_start_timeout` = VALUES(`days_before_turn_start_timeout`),
            `days_to_complete_turn_timeout`  = VALUES(`days_to_complete_turn_timeout`),
            `min_human_players`              = VALUES(`min_human_players`),
            `abandon_warn_threshold`         = VALUES(`abandon_warn_threshold`),
            `abandon_penalty_threshold`      = VALUES(`abandon_penalty_threshold`),
            `abandon_penalty_days`           = VALUES(`abandon_penalty_days`),
            `abandon_penalty_max_active`     = VALUES(`abandon_penalty_max_active`),
            `abandon_penalty_max_create`     = VALUES(`abandon_penalty_max_create`),
            `notify_admin_on_register`       = VALUES(`notify_admin_on_register`)
    ";

    $pdo->exec($sql);
    echo "[GameSettingsSeeder] game_settings row seeded (id=1).\n";
}

// Bootstrap DB connection and run
try {
    $pdo = getDbConnection();
    seedGameSettings($pdo);
    echo "[GameSettingsSeeder] Done.\n";
} catch (Throwable $e) {
    echo "[GameSettingsSeeder] ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
