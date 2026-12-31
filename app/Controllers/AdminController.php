<?php

/**
 * app/Controllers/AdminController.php
 *
 * All admin-only actions. Every method is protected by AdminMiddleware.
 *
 * Sections:
 *   - Dashboard (overview stats)
 *   - User management (search, view, edit, delete)
 *   - Game settings (singleton update)
 *   - Maintenance (stuck/abandoned games, bulk delete old games)
 *   - Audit log (search + paginate)
 *   - Email queue (view, retry, delete)
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Helpers\ViewHelper;
use App\Models\UserModel;
use App\Models\GameModel;
use App\Models\GamePlayerModel;
use App\Models\GameSettingsModel;
use App\Models\AuditLogModel;
use App\Models\EmailQueueModel;
use App\Models\KnownIssueModel;

class AdminController extends BaseController
{
    private UserModel        $users;
    private GameModel        $games;
    private GamePlayerModel  $players;
    private GameSettingsModel $settings;
    private AuditLogModel    $audit;
    private EmailQueueModel  $emailQueue;

    public function __construct()
    {
        $this->users      = new UserModel();
        $this->games      = new GameModel();
        $this->players    = new GamePlayerModel();
        $this->settings   = new GameSettingsModel();
        $this->audit      = new AuditLogModel();
        $this->emailQueue = new EmailQueueModel();
    }

    // ── Dashboard ─────────────────────────────────────────────────────────────

    public function dashboard(array $params = []): void
    {
        $db = $this->db();

        $stats = [
            'total_users'   => (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn(),
            'active_users'  => (int) $db->query("SELECT COUNT(*) FROM users WHERE is_active=1")->fetchColumn(),
            'total_games'   => (int) $db->query("SELECT COUNT(*) FROM games")->fetchColumn(),
            'active_games'  => (int) $db->query("SELECT COUNT(*) FROM games WHERE status='active'")->fetchColumn(),
            'pending_emails'=> (int) $db->query("SELECT COUNT(*) FROM email_queue WHERE status='pending'")->fetchColumn(),
            'failed_emails' => (int) $db->query("SELECT COUNT(*) FROM email_queue WHERE status='failed'")->fetchColumn(),
            'stuck_games'   => count($this->games->getStuckGames()),
        ];

        // Recent registrations (last 7 days)
        $recentUsers = $db->query(
            "SELECT id, username, email, created_at
             FROM users
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY created_at DESC LIMIT 10"
        )->fetchAll();

        $this->render('admin.dashboard', [
            'title'       => 'Admin Dashboard',
            'stats'       => $stats,
            'recentUsers' => $recentUsers,
        ], 'admin');
    }

    // ── User Management ───────────────────────────────────────────────────────

    public function users(array $params = []): void
    {
        $query  = $this->get('q', '');
        $perPage = 25;
        $total  = $query
            ? count($this->users->searchUsers($query, 9999, 0))
            : $this->users->countAll();

        $pagination = ViewHelper::paginate($total, $perPage);
        $userList   = $query
            ? $this->users->searchUsers($query, $perPage, $pagination['offset'])
            : $this->db()->prepare(
                "SELECT id,username,email,real_name,is_active,is_admin,
                        email_verified_at,last_login_at,created_at
                 FROM users ORDER BY username LIMIT :lim OFFSET :off"
              ) && false // handled below
            ;

        // Full list (no search)
        if (!$query) {
            $stmt = $this->db()->prepare(
                "SELECT id,username,email,real_name,is_active,is_admin,
                        email_verified_at,last_login_at,created_at
                 FROM users ORDER BY username LIMIT :lim OFFSET :off"
            );
            $stmt->execute([':lim' => $perPage, ':off' => $pagination['offset']]);
            $userList = $stmt->fetchAll();
        }

        $this->render('admin.users', [
            'title'      => 'User Management',
            'users'      => $userList,
            'query'      => $query,
            'pagination' => $pagination,
        ], 'admin');
    }

    public function userEdit(array $params = []): void
    {
        $targetId = (int)($params['id'] ?? 0);
        $user     = $this->users->findById($targetId);
        $this->notFoundUnless($user);

        $this->render('admin.user_edit', [
            'title'      => 'Edit User: ' . $user['username'],
            'editUser'   => $user,
            // Shown in the Danger Zone so the admin knows what deleting this
            // account will transfer to them.
            'ownedGames' => $this->users->countGamesCreatedBy($targetId),
        ], 'admin');
    }

    public function userUpdate(array $params = []): void
    {
        $targetId   = (int)($params['id'] ?? 0);
        $user       = $this->users->findById($targetId);
        $this->notFoundUnless($user);
        $adminId    = SessionHelper::userId();

        // Prevent admins from removing their own admin flag
        $isAdmin = !empty($_POST['is_admin']) ? 1 : 0;
        if ((int)$targetId === $adminId && !$isAdmin) {
            $this->flashError('You cannot remove your own admin privileges.');
            $this->redirect("/admin/users/{$targetId}/edit");
        }

        $fields = [
            'is_active' => !empty($_POST['is_active'])  ? 1 : 0,
            'is_admin'  => $isAdmin,
        ];

        // Allow forcing email verification
        if (!empty($_POST['force_verify']) && !$user['email_verified_at']) {
            $fields['email_verified_at'] = date('Y-m-d H:i:s');
            $fields['is_active']         = 1;
        }

        $this->users->adminUpdate($targetId, $fields);
        $this->audit->log($adminId, 'admin_user_updated', 'user', $targetId, $fields);

        $this->flashSuccess("User '{$user['username']}' updated.");
        $this->redirect('/admin/users');
    }

    public function userDelete(array $params = []): void
    {
        $targetId = (int)($params['id'] ?? 0);
        $user     = $this->users->findById($targetId);
        $this->notFoundUnless($user);
        $adminId  = SessionHelper::userId();

        // Prevent self-deletion
        if ((int)$targetId === $adminId) {
            $this->flashError('You cannot delete your own account through the admin panel.');
            $this->redirect('/admin/users');
        }

        $username = $user['username'];

        // Games created by this account are transferred to the acting admin;
        // seats in running games are handed to the computer player. Without
        // this the delete hit a foreign-key constraint and returned a 500.
        try {
            $summary = $this->users->deleteUser($targetId, $adminId);
        } catch (\App\Models\UserDeletionException $e) {
            $this->audit->log($adminId, 'admin_user_delete_blocked', 'user', $targetId, [
                'username' => $username,
                'reason'   => $e->getMessage(),
            ]);
            $this->flashError("'{$username}' was not deleted. " . $e->getMessage());
            $this->redirect('/admin/users');
            return;
        } catch (\PDOException $e) {
            $friendly = \App\Models\UserDeletionException::fromPdoException($e);
            if (!$friendly instanceof \App\Models\UserDeletionException) {
                throw $e;
            }
            error_log('[admin] user delete failed: ' . $e->getMessage());
            $this->flashError("'{$username}' was not deleted. " . $friendly->getMessage());
            $this->redirect('/admin/users');
            return;
        }

        $this->audit->log($adminId, 'admin_user_deleted', 'user', $targetId, array_merge(
            ['username' => $username],
            $summary
        ));

        $notes = [];
        if ($summary['games_reassigned'] > 0) {
            $notes[] = $summary['games_reassigned'] . ' game'
                . ($summary['games_reassigned'] === 1 ? '' : 's') . ' transferred to you';
        }
        if ($summary['seats_given_to_computer'] > 0) {
            $notes[] = $summary['seats_given_to_computer'] . ' active seat'
                . ($summary['seats_given_to_computer'] === 1 ? '' : 's') . ' handed to the computer player';
        }
        if ($summary['seats_detached'] > 0) {
            $notes[] = $summary['seats_detached'] . ' finished-game record'
                . ($summary['seats_detached'] === 1 ? '' : 's') . ' kept for history';
        }

        $this->flashSuccess(
            "User '{$username}' has been permanently deleted."
            . ($notes === [] ? '' : ' ' . ucfirst(implode('; ', $notes)) . '.')
        );
        $this->redirect('/admin/users');
    }

    // ── Game Settings ─────────────────────────────────────────────────────────

    public function settingsForm(array $params = []): void
    {
        $this->render('admin.settings', [
            'title'    => 'Game Settings',
            'settings' => $this->settings->get(),
        ], 'admin');
    }

    public function settingsUpdate(array $params = []): void
    {
        $adminId = SessionHelper::userId();

        $data = [
            'max_active_games_per_player'    => $this->postInt('max_active_games_per_player'),
            'days_before_turn_start_timeout' => $this->postInt('days_before_turn_start_timeout'),
            'days_to_complete_turn_timeout'  => $this->postInt('days_to_complete_turn_timeout'),
            'min_human_players'              => $this->postInt('min_human_players'),
            'abandon_warn_threshold'         => $this->postInt('abandon_warn_threshold'),
            'abandon_penalty_threshold'      => $this->postInt('abandon_penalty_threshold'),
            'abandon_penalty_days'           => $this->postInt('abandon_penalty_days'),
            'abandon_penalty_max_active'     => $this->postInt('abandon_penalty_max_active'),
            'abandon_penalty_max_create'     => $this->postInt('abandon_penalty_max_create'),
            // Checkbox: unchecked = not submitted, so default to 0
            'notify_admin_on_register'       => $this->post('notify_admin_on_register') ? 1 : 0,
        ];

        $this->settings->save($data, $adminId);
        $this->audit->log($adminId, 'admin_settings_updated', 'game_settings', 1, $data);

        $this->flashSuccess('Game settings saved.');
        $this->redirect('/admin/settings');
    }

    // ── Maintenance ───────────────────────────────────────────────────────────

    public function maintenance(array $params = []): void
    {
        $stuckGames    = $this->games->getStuckGames();
        $abandonedGames= $this->games->getAbandonedGames(90);
        $oldGames      = $this->games->getOldGames(
            date('Y-m-d', strtotime('-365 days'))
        );

        $this->render('admin.maintenance', [
            'title'          => 'Maintenance',
            'stuckGames'     => $stuckGames,
            'abandonedGames' => $abandonedGames,
            'oldGames'       => $oldGames,
        ], 'admin');
    }

    public function repairGame(array $params = []): void
    {
        $gameId  = (int)($params['id'] ?? 0);
        $game    = $this->games->findWithPlayers($gameId);
        $this->notFoundUnless($game);
        $adminId = SessionHelper::userId();

        $action  = $this->post('action', '');

        match ($action) {
            'abandon' => $this->games->abandon($gameId),
            'advance' => $this->advanceStuckGame($game),
            default   => null,
        };

        $this->audit->log($adminId, 'admin_game_repair', 'game', $gameId, ['action' => $action]);
        $this->flashSuccess("Game #{$gameId} repair action '{$action}' applied.");
        $this->redirect('/admin/maintenance');
    }

    public function deleteOldGames(array $params = []): void
    {
        $adminId = SessionHelper::userId();
        $days    = max(30, $this->postInt('days', 365));
        $oldGames= $this->games->getOldGames(date('Y-m-d', strtotime("-{$days} days")));
        $ids     = array_column($oldGames, 'id');

        $count   = $this->games->deleteByIds($ids);
        $this->audit->log($adminId, 'admin_old_games_deleted', null, null, ['count' => $count, 'days' => $days]);

        $this->flashSuccess("Deleted {$count} completed/abandoned game(s) older than {$days} days.");
        $this->redirect('/admin/maintenance');
    }

    // ── Audit Log ─────────────────────────────────────────────────────────────

    public function auditLog(array $params = []): void
    {
        $filters = [
            'user_id'    => $this->getInt('user_id'),
            'action'     => $this->get('action', ''),
            'ip_address' => $this->get('ip', ''),
            'date_from'  => $this->get('date_from', ''),
            'date_to'    => $this->get('date_to', ''),
        ];
        $filters = array_filter($filters, fn($v) => $v !== null && $v !== '');

        $total      = $this->audit->countSearch($filters);
        $pagination = ViewHelper::paginate($total, 50);
        $entries    = $this->audit->search($filters, 50, $pagination['offset']);

        $this->render('admin.audit_log', [
            'title'      => 'Audit Log',
            'entries'    => $entries,
            'filters'    => $filters,
            'pagination' => $pagination,
            'total'      => $total,
        ], 'admin');
    }

    // ── Email Queue ───────────────────────────────────────────────────────────

    public function emailQueue(array $params = []): void
    {
        $status     = $this->get('status', '');
        $total      = $this->emailQueue->countByStatus($status);
        $pagination = ViewHelper::paginate($total, 50);
        $items      = $this->emailQueue->getAll($status, 50, $pagination['offset']);

        $this->render('admin.email_queue', [
            'title'      => 'Email Queue',
            'items'      => $items,
            'status'     => $status,
            'pagination' => $pagination,
            'total'      => $total,
        ], 'admin');
    }

    public function emailRetry(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->emailQueue->retry($id);
        $this->audit->log(SessionHelper::userId(), 'admin_email_retry', 'email_queue', $id);
        $this->flashSuccess("Email #{$id} queued for retry.");
        $this->redirect('/admin/email-queue');
    }

    public function emailDelete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->emailQueue->deleteItem($id);
        $this->audit->log(SessionHelper::userId(), 'admin_email_deleted', 'email_queue', $id);
        $this->flashSuccess("Email #{$id} deleted from queue.");
        $this->redirect('/admin/email-queue');
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Attempt to unstick a game by advancing to the next active slot.
     */
    private function advanceStuckGame(array $game): void
    {
        $gameId      = (int)$game['id'];
        $currentSlot = (int)$game['current_player_slot'];
        $currentYear = (int)$game['current_year'];

        $nextSlot = $this->players->findNextActiveSlot($gameId, $currentSlot);
        if ($nextSlot === null) {
            $this->games->completeNoWinner($gameId);
            return;
        }

        $isNewYear = $this->players->isNewYearAfterSlot($gameId, $currentSlot);
        $nextYear  = $isNewYear ? $currentYear + 1 : $currentYear;

        $this->games->advanceTurn($gameId, $nextSlot, $nextYear);

        $settings   = (new GameSettingsModel())->get();
        $nextPlayer = $this->players->findBySlot($gameId, $nextSlot);
        if ($nextPlayer && !(int)$nextPlayer['is_computer']) {
            $deadline = date('Y-m-d H:i:s', time() + ($settings['days_before_turn_start_timeout'] * 86400));
            $this->players->setTurnDeadline((int)$nextPlayer['id'], $deadline);
        }
    }

    /**
     * Temporary: test QR code generation methods.
     * Visit /admin/sp-qr-test while logged in as admin.
     * DELETE after debugging.
     */
    public function spQrTest(array $params = []): void
    {
        if (!SessionHelper::isAdmin()) { http_response_code(403); exit('Forbidden'); }

        $fixedUri = 'otpauth://totp/Santa%20Paravia%3Atestuser?secret=NCNJBGH3DL5TPXNOK37IKBVUTL2PI7AL&issuer=Santa%20Paravia&algorithm=SHA1&digits=6&period=30';

        if (!empty($_GET['raw'])) {
            $qr  = \App\Services\QrCodeService::generateDataUri($fixedUri, 8);
            $b64 = substr($qr, strlen('data:image/png;base64,'));
            $png = base64_decode($b64);
            header('Content-Type: image/png');
            header('Content-Disposition: attachment; filename="qr_fixed.webp"');
            header('Content-Length: ' . strlen($png));
            echo $png;
            exit;
        }

        header('Content-Type: text/html; charset=utf-8');

        $qr  = \App\Services\QrCodeService::generateDataUri($fixedUri, 8);
        $b64 = substr($qr, strlen('data:image/png;base64,'));
        $png = base64_decode($b64);
        $w   = unpack('N', substr($png, 16, 4))[1];

        // Read the PNG pixel data to verify alignment pattern at (6,24)
        // With bug: pixel at module (6+2, 24) = module row 8, col 24
        // should be a timing cell (white, since 24 is even... wait timing: dark if even col)
        // After fix: pixel at module (6,24) center = dark (alignment center)
        // and module (6,22) = dark (alignment border), (6,23) = light, etc.
        $mod = 8; $quiet = 4;
        $img = imagecreatefromstring($png);

        // Check module (6,24) - alignment center, should be DARK after fix
        $px6_24_x = (int)(($quiet + 24 + 0.5) * $mod);
        $px6_24_y = (int)(($quiet + 6  + 0.5) * $mod);
        $rgb = imagecolorat($img, $px6_24_x, $px6_24_y);
        $r = ($rgb >> 16) & 0xFF;
        $center_dark = ($r < 128);

        // Check module (6,23) - alignment inner ring, should be LIGHT
        $px6_23_x = (int)(($quiet + 23 + 0.5) * $mod);
        $rgb2 = imagecolorat($img, $px6_23_x, $px6_24_y);
        $r2 = ($rgb2 >> 16) & 0xFF;
        $inner_light = ($r2 >= 128);

        // Check module (6,22) - alignment outer border, should be DARK
        $px6_22_x = (int)(($quiet + 22 + 0.5) * $mod);
        $rgb3 = imagecolorat($img, $px6_22_x, $px6_24_y);
        $r3 = ($rgb3 >> 16) & 0xFF;
        $border_dark = ($r3 < 128);

        $fix_deployed = $center_dark && $inner_light && $border_dark;

        echo '<h2>QR Diagnostic</h2>';
        echo '<p><strong>Fix deployed:</strong> ' . ($fix_deployed ? '✅ YES — alignment pattern at (6,24) is correct' : '❌ NO — still running old code, clear OPcache') . '</p>';
        echo '<p>Module (6,24) center: ' . ($center_dark ? '🟫 DARK ✓' : '⬜ LIGHT ✗') . '</p>';
        echo '<p>Module (6,23) inner: ' . ($inner_light ? '⬜ LIGHT ✓' : '🟫 DARK ✗') . '</p>';
        echo '<p>Module (6,22) border: ' . ($border_dark ? '🟫 DARK ✓' : '⬜ LIGHT ✗') . '</p>';
        echo '<hr>';
        echo '<p><a href="?raw=1" style="font-size:18px; font-weight:bold;">⬇ Download fixed PNG</a></p>';
        echo '<img src="' . htmlspecialchars($qr) . '" width="' . $w . '" height="' . $w . '" style="border:4px solid ' . ($fix_deployed ? 'green' : 'red') . '; display:block; margin:10px 0;">';
        imagedestroy($img);
        exit;
    }

    /**
     * DELETE THIS METHOD AND ITS ROUTE once debugging is complete.
     */
    public function spErrorLog(array $params = []): void
    {
        if (!SessionHelper::isAdmin()) {
            http_response_code(403);
            exit('Forbidden');
        }
        $logFile = BASE_PATH . '/logs/sp_errors.log';
        header('Content-Type: text/plain; charset=utf-8');
        if (!file_exists($logFile)) {
            echo "Log file not found: $logFile\n(No errors have been logged yet, or the logs/ directory was not created.)\n";
        } else {
            $lines = file($logFile, FILE_IGNORE_NEW_LINES);
            // Show last 200 lines
            $lines = array_slice($lines, -200);
            echo implode("\n", $lines) . "\n";
        }
        exit;
    }

    // ── Known Issues ──────────────────────────────────────────────────────────

    public function knownIssues(array $params = []): void
    {
        $model = new KnownIssueModel();
        $this->render('admin.known_issues', [
            'title'  => 'Known Issues',
            'issues' => $model->getAll(),
        ], 'admin');
    }

    public function knownIssueNew(array $params = []): void
    {
        $this->render('admin.known_issue_form', [
            'title'  => 'New Known Issue',
            'issue'  => null,
            'action' => '/admin/known-issues/create',
        ], 'admin');
    }

    public function knownIssueCreate(array $params = []): void
    {
        $model = new KnownIssueModel();
        [$title, $desc, $severity, $status, $sort] = $this->knownIssueFields();

        if ($title === '') {
            $this->flashError('Title is required.');
            $this->redirect('/admin/known-issues/new');
        }

        $id = $model->create($title, $desc, $severity, $status, $sort);
        $this->audit->log(SessionHelper::userId(), 'known_issue_create', 'known_issue', $id);
        $this->flashSuccess('Known issue created.');
        $this->redirect('/admin/known-issues');
    }

    public function knownIssueEdit(array $params = []): void
    {
        $model = new KnownIssueModel();
        $issue = $model->findById((int)($params['id'] ?? 0));
        if (!$issue) {
            $this->flashError('Issue not found.');
            $this->redirect('/admin/known-issues');
        }
        $this->render('admin.known_issue_form', [
            'title'  => 'Edit Known Issue',
            'issue'  => $issue,
            'action' => '/admin/known-issues/' . $issue['id'] . '/update',
        ], 'admin');
    }

    public function knownIssueUpdate(array $params = []): void
    {
        $id    = (int)($params['id'] ?? 0);
        $model = new KnownIssueModel();
        if (!$model->findById($id)) {
            $this->flashError('Issue not found.');
            $this->redirect('/admin/known-issues');
        }

        [$title, $desc, $severity, $status, $sort] = $this->knownIssueFields();

        if ($title === '') {
            $this->flashError('Title is required.');
            $this->redirect("/admin/known-issues/{$id}/edit");
        }

        $model->save($id, $title, $desc, $severity, $status, $sort);
        $this->audit->log(SessionHelper::userId(), 'known_issue_update', 'known_issue', $id);
        $this->flashSuccess('Known issue updated.');
        $this->redirect('/admin/known-issues');
    }

    public function knownIssueDelete(array $params = []): void
    {
        $id    = (int)($params['id'] ?? 0);
        $model = new KnownIssueModel();
        if ($model->findById($id)) {
            $model->remove($id);
            $this->audit->log(SessionHelper::userId(), 'known_issue_delete', 'known_issue', $id);
            $this->flashSuccess('Known issue deleted.');
        }
        $this->redirect('/admin/known-issues');
    }

    /** Parse and sanitise the shared known-issue form fields. */
    private function knownIssueFields(): array
    {
        $allowed_severity = ['low', 'medium', 'high', 'critical'];
        $allowed_status   = ['open', 'investigating', 'resolved'];

        $title    = trim($this->post('title',       ''));
        $desc     = trim($this->post('description', ''));
        $severity = $this->post('severity', 'medium');
        $status   = $this->post('status',   'open');
        $sort     = (int) $this->post('sort_order', '0');

        if (!in_array($severity, $allowed_severity, true)) $severity = 'medium';
        if (!in_array($status,   $allowed_status,   true)) $status   = 'open';

        return [$title, $desc, $severity, $status, $sort];
    }
}
