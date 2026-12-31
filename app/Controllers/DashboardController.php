<?php

/**
 * app/Controllers/DashboardController.php
 *
 * Player dashboard: lists active and completed games for the current user.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\GameModel;
use App\Models\GameSettingsModel;

class DashboardController extends BaseController
{
    public function index(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $games    = new GameModel();
        $settings = (new GameSettingsModel())->get();

        // Fetch active games with player row for this user
        $activeGames = $this->db()->prepare(
            "SELECT g.id, g.name, g.status, g.current_year, g.current_player_slot,
                    gp.slot, gp.player_name, gp.city_state_name, gp.title_level,
                    gp.sex, gp.turn_deadline, gp.title,
                    (SELECT COUNT(*) FROM game_players WHERE game_id = g.id AND is_computer = 0 AND status = 'active') AS human_count,
                    (SELECT COUNT(*) FROM game_players WHERE game_id = g.id AND is_computer = 1 AND status = 'active') AS ai_count
             FROM games g
             JOIN game_players gp ON gp.game_id = g.id AND gp.user_id = :uid AND gp.status = 'active'
             WHERE g.status = 'active'
             ORDER BY (g.current_player_slot = gp.slot) DESC, g.updated_at DESC"
        );
        $activeGames->execute([':uid' => $userId]);
        $activeGames = $activeGames->fetchAll();

        // Fetch completed games
        $completedGames = $this->db()->prepare(
            "SELECT g.id, g.name, g.status, g.ended_at,
                    gp.player_name, gp.city_state_name, gp.status AS player_status,
                    gp.title AS final_title,
                    (SELECT COUNT(*) FROM game_players WHERE game_id = g.id AND is_computer = 0) AS human_count
             FROM games g
             JOIN game_players gp ON gp.game_id = g.id AND gp.user_id = :uid
             WHERE g.status IN ('completed','abandoned')
             ORDER BY g.ended_at DESC
             LIMIT 20"
        );
        $completedGames->execute([':uid' => $userId]);
        $completedGames = $completedGames->fetchAll();

        $user = $_SESSION['user'] ?? [];

        $this->render('dashboard', [
            'title'          => 'Dashboard',
            'username'       => $user['username'] ?? 'Ruler',
            'activeGames'    => $activeGames,
            'completedGames' => $completedGames,
            'settings'       => $settings,
        ]);
    }
}
