<?php

/**
 * app/Models/GamePlayerModel.php
 *
 * All database operations for the `game_players` and `turn_history` tables.
 * Manages per-player state, turn order resolution, elimination,
 * and turn history recording.
 */

declare(strict_types=1);

namespace App\Models;

class GamePlayerModel extends BaseModel
{
    // ── Lookups ───────────────────────────────────────────────────────────────

    /**
     * Find a player row by its primary key.
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT gp.*, u.username, u.on_vacation, u.email_notify_freq
             FROM `game_players` gp
             LEFT JOIN `users` u ON u.id = gp.user_id
             WHERE gp.`id` = :id LIMIT 1",
            [':id' => $id]
        );
    }

    /**
     * Find a player by game + slot number.
     *
     * @return array<string,mixed>|null
     */
    public function findBySlot(int $gameId, int $slot): ?array
    {
        return $this->fetchOne(
            "SELECT gp.*, u.username, u.on_vacation, u.email_notify_freq, u.email
             FROM `game_players` gp
             LEFT JOIN `users` u ON u.id = gp.user_id
             WHERE gp.`game_id` = :gid AND gp.`slot` = :slot LIMIT 1",
            [':gid' => $gameId, ':slot' => $slot]
        );
    }

    /**
     * Find a user's player row within a specific game.
     *
     * @return array<string,mixed>|null
     */
    public function findByUserAndGame(int $userId, int $gameId): ?array
    {
        return $this->fetchOne(
            "SELECT gp.*, u.username, u.email
             FROM `game_players` gp
             LEFT JOIN `users` u ON u.id = gp.user_id
             WHERE gp.`game_id` = :gid AND gp.`user_id` = :uid LIMIT 1",
            [':gid' => $gameId, ':uid' => $userId]
        );
    }

    /**
     * Return all players for a game, ordered by slot.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getPlayersForGame(int $gameId): array
    {
        return $this->fetchAll(
            "SELECT gp.*, u.username, u.on_vacation, u.email, u.email_notify_freq
             FROM `game_players` gp
             LEFT JOIN `users` u ON u.id = gp.user_id
             WHERE gp.`game_id` = :gid
             ORDER BY gp.`slot`",
            [':gid' => $gameId]
        );
    }

    /**
     * Return only active (non-eliminated) players for a game.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getActivePlayers(int $gameId): array
    {
        return $this->fetchAll(
            "SELECT gp.*, u.username, u.on_vacation, u.email, u.email_notify_freq
             FROM `game_players` gp
             LEFT JOIN `users` u ON u.id = gp.user_id
             WHERE gp.`game_id` = :gid AND gp.`status` = 'active'
             ORDER BY gp.`slot`",
            [':gid' => $gameId]
        );
    }

    /**
     * Return all human (non-computer) active players for a game.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getHumanPlayers(int $gameId): array
    {
        return $this->fetchAll(
            "SELECT gp.*, u.username, u.email, u.email_notify_freq
             FROM `game_players` gp
             JOIN `users` u ON u.id = gp.user_id
             WHERE gp.`game_id`    = :gid
               AND gp.`is_computer` = 0
               AND gp.`status`     = 'active'
             ORDER BY gp.`slot`",
            [':gid' => $gameId]
        );
    }

    // ── Creation ──────────────────────────────────────────────────────────────

    /**
     * Insert a game_players row with full initial state (R004 values).
     *
     * @param array<string,mixed> $data
     * @return int  New row ID
     */
    public function create(array $data): int
    {
        // Determine opening title based on sex
        $title = ($data['sex'] === 'female') ? 'Lady' : 'Sir';
        if (isset($data['title'])) {
            $title = $data['title'];
        }

        // Random year of death between 1421 and 1455
        $yearOfDeath = $data['year_of_death']
            ?? random_int(GAME_YEAR_OF_DEATH_MIN, GAME_YEAR_OF_DEATH_MAX);

        return $this->insert('game_players', [
            'game_id'              => $data['game_id'],
            'user_id'              => $data['user_id'] ?? null,
            'slot'                 => $data['slot'],
            'player_name'          => $data['player_name'],
            'city_state_name'      => $data['city_state_name'],
            'sex'                  => $data['sex'],
            'title'                => $title,
            'title_level'          => 1,
            'is_computer'          => (int) ($data['is_computer'] ?? 0),
            'status'               => 'active',
            'year_of_death'        => $yearOfDeath,
            'treasury'             => $data['treasury']             ?? 1000,
            'land'                 => $data['land']                 ?? 10000,
            'grain'                => $data['grain']                ?? 5000,
            'grain_reserve'        => $data['grain_reserve']        ?? 5000,
            'serfs'                => $data['serfs']                ?? 2000,
            'soldiers'             => $data['soldiers']             ?? 25,
            'merchants'            => $data['merchants']            ?? 25,
            'nobles'               => $data['nobles']               ?? 4,
            'clergy'               => $data['clergy']               ?? 5,
            'markets'              => $data['markets']              ?? 5,
            'woolen_mills_pct'     => $data['woolen_mills_pct']     ?? 5.00,
            'palace_level_pct'     => $data['palace_level_pct']     ?? 14.29,
            'cathedral_level_pct'  => $data['cathedral_level_pct']  ?? 10.00,
            'customs_tax'          => $data['customs_tax']          ?? 25,
            'sales_tax'            => $data['sales_tax']            ?? 15,
            'income_tax'           => $data['income_tax']           ?? 10,
            'justice_level'        => $data['justice_level']        ?? 2,
        ]);
    }

    // ── State updates ─────────────────────────────────────────────────────────

    /**
     * Persist a full player state snapshot after turn processing.
     *
     * @param array<string,mixed> $state  All game_players columns to update
     */
    public function updateState(int $playerId, array $state): void
    {
        $allowed = [
            'treasury', 'land', 'grain', 'grain_reserve', 'serfs',
            'soldiers', 'merchants', 'nobles', 'clergy', 'markets',
            'woolen_mills_pct', 'palace_level_pct', 'cathedral_level_pct',
            'customs_tax', 'sales_tax', 'income_tax', 'justice_level',
            'title', 'title_level', 'status',
            'eliminated_year', 'elimination_reason', 'year_of_death',
            'turn_deadline',
        ];

        $data = array_intersect_key($state, array_flip($allowed));

        if (!empty($data)) {
            $this->update('game_players', $data, '`id` = :id', [':id' => $playerId]);
        }
    }

    /**
     * Set (or clear) the turn deadline for a player.
     */
    public function setTurnDeadline(int $playerId, ?string $deadline): void
    {
        $this->update(
            'game_players',
            ['turn_deadline' => $deadline],
            '`id` = :id',
            [':id' => $playerId]
        );
    }

    /**
     * Persist the harvest roll for the current turn.
     * Called once on the player's first page load of their turn.
     * wi = weather table index (0-8), rp = rat percentage (0-50).
     */
    public function setPendingHarvest(int $playerId, int $wi, int $rp): void
    {
        $this->update(
            'game_players',
            ['pending_harvest_wi' => $wi, 'pending_harvest_rp' => $rp],
            '`id` = :id',
            [':id' => $playerId]
        );
    }

    /**
     * Clear the pending harvest roll once the turn has been successfully submitted.
     */
    public function clearPendingHarvest(int $playerId): void
    {
        $this->update(
            'game_players',
            ['pending_harvest_wi' => null, 'pending_harvest_rp' => null],
            '`id` = :id',
            [':id' => $playerId]
        );
    }

    // ── Elimination ───────────────────────────────────────────────────────────

    /**
     * Eliminate a player with a reason and in-game year.
     *
     * @param string $reason  'dead' | 'bankrupt' | 'conquered'
     */
    public function eliminate(int $playerId, string $reason, int $gameYear): void
    {
        $this->update(
            'game_players',
            [
                'status'             => $reason,
                'elimination_reason' => $reason,
                'eliminated_year'    => $gameYear,
                'turn_deadline'      => null,
            ],
            '`id` = :id',
            [':id' => $playerId]
        );
    }

    /**
     * Mark a player as having voluntarily left a game.
     * Sets status = 'left' and clears their turn deadline.
     */
    public function leaveGame(int $playerId, int $gameYear): void
    {
        $this->update(
            'game_players',
            [
                'status'             => 'left',
                'elimination_reason' => 'left',
                'eliminated_year'    => $gameYear,
                'turn_deadline'      => null,
            ],
            '`id` = :id',
            [':id' => $playerId]
        );
    }

    /**
     * Mark a player as the winner.
     */
    public function markWinner(int $playerId): void
    {
        $this->update(
            'game_players',
            ['status' => 'winner'],
            '`id` = :id',
            [':id' => $playerId]
        );
    }

    // ── Turn order ────────────────────────────────────────────────────────────

    /**
     * Find the next active player slot after the given slot (wraps around).
     * Returns null if no other active players exist.
     */
    public function findNextActiveSlot(int $gameId, int $currentSlot, int $totalSlots = 6): ?int
    {
        $players = $this->fetchAll(
            "SELECT `slot` FROM `game_players`
             WHERE `game_id` = :gid AND `status` = 'active'
             ORDER BY `slot`",
            [':gid' => $gameId]
        );

        if (empty($players)) {
            return null;
        }

        $slots = array_column($players, 'slot');

        // Look for a slot greater than currentSlot first (next in turn order)
        foreach ($slots as $slot) {
            if ($slot > $currentSlot) {
                return (int) $slot;
            }
        }

        // Wrap around to the first slot (new year)
        return (int) $slots[0];
    }

    /**
     * Returns true when wrapping around indicates a new game year should start.
     * That is, all slots > currentSlot are eliminated, so we've wrapped.
     */
    public function isNewYearAfterSlot(int $gameId, int $currentSlot): bool
    {
        $count = (int) $this->fetchScalar(
            "SELECT COUNT(*) FROM `game_players`
             WHERE `game_id` = :gid AND `status` = 'active' AND `slot` > :slot",
            [':gid' => $gameId, ':slot' => $currentSlot]
        );

        return $count === 0;
    }

    /**
     * Count active players remaining in a game.
     */
    public function countActivePlayers(int $gameId): int
    {
        return $this->count(
            'game_players',
            '`game_id` = :gid AND `status` = \'active\'',
            [':gid' => $gameId]
        );
    }

    // ── Turn history ──────────────────────────────────────────────────────────

    /**
     * Record a turn in turn_history.
     *
     * @param array<string,mixed> $turnData    Player decisions
     * @param array<string,mixed> $outcomes    Engine-calculated results
     */
    public function recordTurn(
        int    $gameId,
        int    $playerSlot,
        int    $gameYear,
        array  $turnData,
        array  $outcomes,
        string $startedAt,
        bool   $timedOut = false
    ): int {
        return $this->insert('turn_history', [
            'game_id'      => $gameId,
            'player_slot'  => $playerSlot,
            'game_year'    => $gameYear,
            'turn_data'    => json_encode($turnData),
            'outcomes'     => json_encode($outcomes),
            'started_at'   => $startedAt,
            'completed_at' => $timedOut ? null : date('Y-m-d H:i:s'),
            'timed_out'    => (int) $timedOut,
        ]);
    }

    /**
     * Fetch turn history for a game, newest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getTurnHistory(int $gameId, int $limit = 100): array
    {
        $rows = $this->fetchAll(
            "SELECT th.*, gp.player_name, gp.city_state_name
             FROM `turn_history` th
             JOIN `game_players` gp
                  ON gp.game_id = th.game_id AND gp.slot = th.player_slot
             WHERE th.`game_id` = :gid
             ORDER BY th.`game_year` DESC, th.`player_slot` ASC
             LIMIT " . (int) $limit,
            [':gid' => $gameId]
        );

        // Decode JSON columns
        foreach ($rows as &$row) {
            $row['turn_data'] = json_decode($row['turn_data'], true);
            $row['outcomes']  = json_decode($row['outcomes'],  true);
        }

        return $rows;
    }

    /**
     * Fetch a single turn history record for a player and year.
     *
     * @return array<string,mixed>|null
     */
    public function getTurnForYear(int $gameId, int $slot, int $year): ?array
    {
        $row = $this->fetchOne(
            "SELECT * FROM `turn_history`
             WHERE `game_id` = :gid AND `player_slot` = :slot AND `game_year` = :year
             LIMIT 1",
            [':gid' => $gameId, ':slot' => $slot, ':year' => $year]
        );

        if ($row !== null) {
            $row['turn_data'] = json_decode($row['turn_data'], true);
            $row['outcomes']  = json_decode($row['outcomes'],  true);
        }

        return $row;
    }
}
