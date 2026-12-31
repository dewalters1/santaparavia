<?php

/**
 * app/Models/GameSettingsModel.php
 *
 * Manages the game_settings singleton row (id = 1).
 * All game-wide configuration is stored here and editable by admins.
 */

declare(strict_types=1);

namespace App\Models;

class GameSettingsModel extends BaseModel
{
    private const ROW_ID = 1;

    // Cached settings to avoid repeated DB reads within a request
    private ?array $cache = null;

    /**
     * Return the current settings row, using in-request cache.
     *
     * @return array<string,mixed>
     */
    public function get(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $row = $this->fetchOne(
            "SELECT * FROM `game_settings` WHERE `id` = :id LIMIT 1",
            [':id' => self::ROW_ID]
        );

        // Return defaults if the row is missing (should not happen after seeding)
        $this->cache = $row ?? [
            'id'                                => self::ROW_ID,
            'max_active_games_per_player'       => 5,
            'days_before_turn_start_timeout'    => 7,
            'days_to_complete_turn_timeout'     => 3,
            'min_human_players'                 => 1,
            'abandon_warn_threshold'            => 2,
            'abandon_penalty_threshold'         => 3,
            'abandon_penalty_days'              => 30,
            'abandon_penalty_max_active'        => 2,
            'abandon_penalty_max_create'        => 1,
            'notify_admin_on_register'          => 1,
        ];

        return $this->cache;
    }

    /**
     * Update the singleton settings row.
     *
     * @param array<string,mixed> $data   Allowed keys:
     *                                    max_active_games_per_player,
     *                                    days_before_turn_start_timeout,
     *                                    days_to_complete_turn_timeout,
     *                                    min_human_players
     * @param int $updatedBy              Admin user ID making the change
     */
    public function save(array $data, int $updatedBy): void
    {
        $allowed = [
            'max_active_games_per_player',
            'days_before_turn_start_timeout',
            'days_to_complete_turn_timeout',
            'min_human_players',
            'abandon_warn_threshold',
            'abandon_penalty_threshold',
            'abandon_penalty_days',
            'abandon_penalty_max_active',
            'abandon_penalty_max_create',
            'notify_admin_on_register',
        ];

        $clean = array_intersect_key($data, array_flip($allowed));

        // Enforce safe ranges
        if (isset($clean['max_active_games_per_player'])) {
            $clean['max_active_games_per_player'] = max(1, min(20, (int) $clean['max_active_games_per_player']));
        }
        if (isset($clean['days_before_turn_start_timeout'])) {
            $clean['days_before_turn_start_timeout'] = max(1, min(30, (int) $clean['days_before_turn_start_timeout']));
        }
        if (isset($clean['days_to_complete_turn_timeout'])) {
            $clean['days_to_complete_turn_timeout'] = max(1, min(14, (int) $clean['days_to_complete_turn_timeout']));
        }
        if (isset($clean['min_human_players'])) {
            $clean['min_human_players'] = max(1, min(GAME_MAX_PLAYERS, (int) $clean['min_human_players']));
        }
        if (isset($clean['abandon_warn_threshold'])) {
            $clean['abandon_warn_threshold'] = max(1, min(10, (int) $clean['abandon_warn_threshold']));
        }
        if (isset($clean['abandon_penalty_threshold'])) {
            $clean['abandon_penalty_threshold'] = max(1, min(10, (int) $clean['abandon_penalty_threshold']));
        }
        if (isset($clean['abandon_penalty_days'])) {
            $clean['abandon_penalty_days'] = max(1, min(365, (int) $clean['abandon_penalty_days']));
        }
        if (isset($clean['abandon_penalty_max_active'])) {
            $clean['abandon_penalty_max_active'] = max(0, min(20, (int) $clean['abandon_penalty_max_active']));
        }
        if (isset($clean['abandon_penalty_max_create'])) {
            $clean['abandon_penalty_max_create'] = max(0, min(20, (int) $clean['abandon_penalty_max_create']));
        }

        $clean['updated_by'] = $updatedBy;

        $this->update(
            'game_settings',
            $clean,
            '`id` = :id',
            [':id' => self::ROW_ID]
        );

        // Bust cache
        $this->cache = null;
    }
}
