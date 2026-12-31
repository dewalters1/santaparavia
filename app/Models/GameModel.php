<?php

/**
 * app/Models/GameModel.php
 *
 * All database operations for the `games` table.
 * Handles game lifecycle: creation, status transitions,
 * turn advancement, win/end conditions, and admin queries.
 */

declare(strict_types=1);

namespace App\Models;

class GameModel extends BaseModel
{
    // ── Lookups ───────────────────────────────────────────────────────────────

    /**
     * Find a game by primary key.
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM `games` WHERE `id` = :id LIMIT 1",
            [':id' => $id]
        );
    }

    /**
     * Find a game with all its players in one query (joined).
     * Returns the game row with a nested 'players' key.
     *
     * @return array<string,mixed>|null
     */
    public function findWithPlayers(int $gameId): ?array
    {
        $game = $this->findById($gameId);
        if ($game === null) {
            return null;
        }

        $players = $this->fetchAll(
            "SELECT gp.*, u.username, u.on_vacation
             FROM `game_players` gp
             LEFT JOIN `users` u ON u.id = gp.user_id
             WHERE gp.`game_id` = :gid
             ORDER BY gp.`slot`",
            [':gid' => $gameId]
        );

        $game['players'] = $players;
        return $game;
    }

    // ── Dashboard queries ─────────────────────────────────────────────────────

    /**
     * Return all active/pending games for a given user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getActiveGamesForUser(int $userId): array
    {
        return $this->fetchAll(
            "SELECT g.*,
                    gp.slot,
                    gp.player_name,
                    gp.city_state_name,
                    gp.title,
                    gp.title_level,
                    gp.status        AS player_status,
                    gp.turn_deadline,
                    (SELECT COUNT(*) FROM `game_players` gp2
                     WHERE gp2.game_id = g.id AND gp2.is_computer = 0) AS human_count,
                    (SELECT COUNT(*) FROM `game_players` gp3
                     WHERE gp3.game_id = g.id AND gp3.is_computer = 1) AS ai_count
             FROM `games` g
             JOIN `game_players` gp ON gp.game_id = g.id AND gp.user_id = :uid
             WHERE g.`status` IN ('pending','active')
               AND gp.`status` = 'active'
             ORDER BY g.`updated_at` DESC",
            [':uid' => $userId]
        );
    }

    /**
     * Return all completed/ended games for a given user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getCompletedGamesForUser(int $userId): array
    {
        return $this->fetchAll(
            "SELECT g.*,
                    gp.slot,
                    gp.player_name,
                    gp.title         AS final_title,
                    gp.status        AS player_status,
                    gp.eliminated_year,
                    gp.elimination_reason,
                    (SELECT COUNT(*) FROM `game_players` gp2
                     WHERE gp2.game_id = g.id AND gp2.is_computer = 0) AS human_count
             FROM `games` g
             JOIN `game_players` gp ON gp.game_id = g.id AND gp.user_id = :uid
             WHERE g.`status` IN ('completed','abandoned')
                OR gp.`status` IN ('dead','bankrupt','conquered','winner')
             ORDER BY g.`ended_at` DESC",
            [':uid' => $userId]
        );
    }

    // ── Creation ──────────────────────────────────────────────────────────────

    /**
     * Insert a new game record and return its ID.
     *
     * @param array<string,mixed> $data  Keys: name, created_by
     */
    public function create(array $data): int
    {
        return $this->insert('games', [
            'name'               => $data['name'],
            'status'             => 'pending',
            'current_year'       => GAME_START_YEAR,
            'current_player_slot'=> 1,
            'created_by'         => $data['created_by'],
        ]);
    }

    // ── Status transitions ────────────────────────────────────────────────────

    /**
     * Set the game to 'active' and record the first turn start time.
     */
    public function activate(int $gameId): void
    {
        $this->update(
            'games',
            ['status' => 'active', 'turn_started_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    /**
     * Advance the turn to the next player slot.
     *
     * @param int $nextSlot      The slot number of the next active player
     * @param int $currentYear   The current in-game year (may have incremented)
     */
    public function advanceTurn(int $gameId, int $nextSlot, int $currentYear): void
    {
        $this->update(
            'games',
            [
                'current_player_slot' => $nextSlot,
                'current_year'        => $currentYear,
                'turn_started_at'     => date('Y-m-d H:i:s'),
            ],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    /**
     * Mark a game as completed with a winner.
     */
    public function complete(int $gameId, int $winnerSlot): void
    {
        $this->update(
            'games',
            [
                'status'      => 'completed',
                'winner_slot' => $winnerSlot,
                'ended_at'    => date('Y-m-d H:i:s'),
            ],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    /**
     * Mark a game as completed with no winner (all players eliminated).
     */
    public function completeNoWinner(int $gameId): void
    {
        $this->update(
            'games',
            ['status' => 'completed', 'ended_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    /**
     * Mark a game as abandoned.
     */
    public function abandon(int $gameId): void
    {
        $this->update(
            'games',
            ['status' => 'abandoned', 'ended_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    /**
     * Mark a game as stuck (admin flag).
     */
    public function markStuck(int $gameId): void
    {
        $this->update(
            'games',
            ['status' => 'stuck'],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    // ── Turn management ───────────────────────────────────────────────────────

    /**
     * Clear turn_started_at (e.g. between rounds before a player starts).
     */
    public function clearTurnStarted(int $gameId): void
    {
        $this->update(
            'games',
            ['turn_started_at' => null],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    /**
     * Record when a player begins their turn.
     */
    public function recordTurnStarted(int $gameId): void
    {
        $this->update(
            'games',
            ['turn_started_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $gameId]
        );
    }

    // ── Active game count (for creation limit) ────────────────────────────────

    /**
     * Count active/pending games a user is currently participating in.
     */
    public function countActiveGamesForUser(int $userId): int
    {
        return (int) $this->fetchScalar(
            "SELECT COUNT(*)
             FROM `games` g
             JOIN `game_players` gp ON gp.game_id = g.id AND gp.user_id = :uid
             WHERE g.`status` IN ('pending','active')
               AND gp.`status` = 'active'",
            [':uid' => $userId]
        );
    }

    // ── Timeout queries (used by TurnTimeoutService) ──────────────────────────

    /**
     * Return all active games with their current player's deadline info.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getActiveGamesForTimeoutCheck(): array
    {
        return $this->fetchAll(
            "SELECT g.*,
                    gp.id            AS player_id,
                    gp.user_id,
                    gp.player_name,
                    gp.slot,
                    gp.turn_deadline,
                    gp.status        AS player_status,
                    u.on_vacation
             FROM `games` g
             JOIN `game_players` gp
                  ON gp.game_id = g.id
                 AND gp.slot    = g.current_player_slot
             LEFT JOIN `users` u ON u.id = gp.user_id
             WHERE g.`status` = 'active'"
        );
    }

    // ── Admin / maintenance queries ───────────────────────────────────────────

    /**
     * Return games completed/abandoned before a given date.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getOldGames(string $beforeDate): array
    {
        return $this->fetchAll(
            "SELECT g.id, g.name, g.status, g.ended_at,
                    (SELECT COUNT(*) FROM `game_players` gp WHERE gp.game_id = g.id) AS player_count
             FROM `games` g
             WHERE g.`status`   IN ('completed','abandoned')
               AND g.`ended_at` <  :before
             ORDER BY g.`ended_at`",
            [':before' => $beforeDate]
        );
    }

    /**
     * Return active games with no turn activity since $inactiveDays ago.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getAbandonedGames(int $inactiveDays = 90): array
    {
        return $this->fetchAll(
            "SELECT g.*
             FROM `games` g
             WHERE g.`status` = 'active'
               AND (
                   g.`turn_started_at` IS NULL
                   OR g.`turn_started_at` < DATE_SUB(NOW(), INTERVAL :days DAY)
               )
             ORDER BY g.`turn_started_at`",
            [':days' => $inactiveDays]
        );
    }

    /**
     * Return games that appear to be stuck.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getStuckGames(): array
    {
        return $this->fetchAll(
            "SELECT DISTINCT g.*
             FROM `games` g
             LEFT JOIN `game_players` gp
                  ON gp.game_id = g.id
                 AND gp.slot    = g.current_player_slot
             WHERE g.`status` = 'active'
               AND (
                   -- Current slot points to a non-active player
                   (gp.id IS NOT NULL AND gp.`status` != 'active')
                   -- turn_started_at NULL for over 24 hours
                   OR (g.`turn_started_at` IS NULL
                       AND g.`updated_at` < DATE_SUB(NOW(), INTERVAL 24 HOUR))
               )
             ORDER BY g.`updated_at`"
        );
    }

    /**
     * Delete games by IDs (hard delete, cascades to players/history).
     *
     * @param int[] $gameIds
     */
    public function deleteByIds(array $gameIds): int
    {
        if (empty($gameIds)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($gameIds), '?'));
        $stmt = $this->execute(
            "DELETE FROM `games` WHERE `id` IN ({$placeholders})",
            $gameIds
        );

        return $stmt->rowCount();
    }

    /**
     * Admin: force-set game status and current player slot.
     */
    public function adminRepair(int $gameId, array $fields): void
    {
        $allowed = ['status', 'current_player_slot', 'turn_started_at'];
        $data    = array_intersect_key($fields, array_flip($allowed));

        if (!empty($data)) {
            $this->update('games', $data, '`id` = :id', [':id' => $gameId]);
        }
    }
}
