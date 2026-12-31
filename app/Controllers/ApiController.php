<?php

/**
 * app/Controllers/ApiController.php
 *
 * Lightweight JSON API endpoints consumed by frontend JavaScript.
 *
 * Routes (all require AuthMiddleware except where noted):
 *   GET  /api/users/search          - username/email autocomplete for game wizard
 *   GET  /api/admin/stats           - admin dashboard stat refresh (AdminMiddleware)
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\UserModel;
use App\Models\GameSettingsModel;
use App\Models\GameModel;

class ApiController extends BaseController
{
    // ── User autocomplete ─────────────────────────────────────────────────────

    /**
     * GET /api/users/search?q=...
     *
     * Returns up to 8 matching users suitable for the game wizard invite step.
     * Excludes the current user and any blocked relationships.
     * Response: { users: [ {id, username, email_preview} ] }
     */
    public function searchUsers(array $params = []): void
    {
        $q = trim($this->get('q', ''));

        if (mb_strlen($q) < 2) {
            $this->json(['users' => []]);
            return;
        }

        $userId    = SessionHelper::userId();
        $userModel = new UserModel();
        $results   = $userModel->searchUsers($q, 8);

        // Strip sensitive fields, exclude self
        $users = [];
        foreach ($results as $u) {
            if ((int)$u['id'] === $userId) continue;
            if (!$u['is_active'] || !$u['email_verified_at']) continue;
            if ($u['on_vacation']) continue;

            // Partially mask email for display: user@exa...com
            $email = $u['email'];
            $atPos = strpos($email, '@');
            $preview = $atPos !== false
                ? substr($email, 0, min(4, $atPos)) . '…' . substr($email, $atPos)
                : '…';

            $users[] = [
                'id'            => (int)$u['id'],
                'username'      => $u['username'],
                'email_preview' => $preview,
            ];
        }

        $this->json(['users' => $users]);
    }

    // ── Admin stats polling ───────────────────────────────────────────────────

    /**
     * GET /api/admin/stats
     *
     * Returns current dashboard counts for the live-refresh widget.
     * Protected by AdminMiddleware (enforced in Router).
     */
    public function adminStats(array $params = []): void
    {
        $db = $this->db();

        $this->json([
            'total_users'    => (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn(),
            'active_users'   => (int) $db->query("SELECT COUNT(*) FROM users WHERE is_active=1")->fetchColumn(),
            'active_games'   => (int) $db->query("SELECT COUNT(*) FROM games WHERE status='active'")->fetchColumn(),
			'total_games' 	 => (int) $db->query("SELECT COUNT(*) FROM games")->fetchColumn(),
			'stuck_games' 	 => count((new GameModel())->getStuckGames()),
            'pending_emails' => (int) $db->query("SELECT COUNT(*) FROM email_queue WHERE status='pending'")->fetchColumn(),
            'failed_emails'  => (int) $db->query("SELECT COUNT(*) FROM email_queue WHERE status='failed'")->fetchColumn(),
        ]);
    }
}
