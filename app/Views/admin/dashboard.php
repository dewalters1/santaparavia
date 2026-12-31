<?php
/**
 * app/Views/admin/dashboard.php
 */
use App\Helpers\ViewHelper;
?>
<h1 class="page-title">Admin Dashboard</h1>

<!-- ── Stat cards ────────────────────────────────────────────────────────── -->
<div class="admin-stat-grid">
    <div class="admin-stat-card">
        <div class="admin-stat-value" data-stat="total_users"><?= ViewHelper::number($stats['total_users']) ?></div>
        <div class="admin-stat-label">Total Users</div>
    </div>
    <div class="admin-stat-card">
        <div class="admin-stat-value" data-stat="active_users"><?= ViewHelper::number($stats['active_users']) ?></div>
        <div class="admin-stat-label">Active Users</div>
    </div>
    <div class="admin-stat-card">
        <div class="admin-stat-value" data-stat="total_games"><?= ViewHelper::number($stats['total_games']) ?></div>
        <div class="admin-stat-label">Total Games</div>
    </div>
    <div class="admin-stat-card">
        <div class="admin-stat-value" data-stat="active_games"><?= ViewHelper::number($stats['active_games']) ?></div>
        <div class="admin-stat-label">Active Games</div>
    </div>
    <div class="admin-stat-card <?= $stats['stuck_games'] > 0 ? 'admin-stat-card--danger' : '' ?>">
        <div class="admin-stat-value" data-stat="stuck_games"><?= ViewHelper::number($stats['stuck_games']) ?></div>
        <div class="admin-stat-label">Stuck Games</div>
    </div>
    <div class="admin-stat-card <?= $stats['pending_emails'] > 0 ? 'admin-stat-card--warn' : '' ?>">
        <div class="admin-stat-value" data-stat="pending-emails"><?= ViewHelper::number($stats['pending_emails']) ?></div>
        <div class="admin-stat-label">Pending Emails</div>
    </div>
    <div class="admin-stat-card <?= $stats['failed_emails'] > 0 ? 'admin-stat-card--danger' : '' ?>">
        <div class="admin-stat-value" data-stat="failed_emails"><?= ViewHelper::number($stats['failed_emails']) ?></div>
        <div class="admin-stat-label">Failed Emails</div>
    </div>
</div>

<!-- ── Quick action links ────────────────────────────────────────────────── -->
<?php if ($stats['stuck_games'] > 0 || $stats['failed_emails'] > 0): ?>
<div class="admin-alerts">
    <?php if ($stats['stuck_games'] > 0): ?>
        <div class="alert alert-warning">
            <span class="alert-icon">⚠</span>
            <span class="alert-message">
                <?= $stats['stuck_games'] ?> stuck game(s) require attention.
                <a href="/admin/maintenance">Go to Maintenance →</a>
            </span>
        </div>
    <?php endif; ?>
    <?php if ($stats['failed_emails'] > 0): ?>
        <div class="alert alert-error">
            <span class="alert-icon">✕</span>
            <span class="alert-message">
                <?= $stats['failed_emails'] ?> email(s) failed to send.
                <a href="/admin/email-queue?status=failed">View Queue →</a>
            </span>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ── Recent registrations ──────────────────────────────────────────────── -->
<section class="admin-section">
    <h2 class="section-title">Recent Registrations (last 7 days)</h2>
    <?php if (empty($recentUsers)): ?>
        <p class="empty-state-msg">No new registrations in the last 7 days.</p>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr><th>Username</th><th>Email</th><th>Registered</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($recentUsers as $u): ?>
                    <tr>
                        <td><?= h($u['username']) ?></td>
                        <td><?= h($u['email']) ?></td>
                        <td><?= ViewHelper::timeAgo($u['created_at']) ?></td>
                        <td><a href="/admin/users/<?= (int)$u['id'] ?>/edit" class="btn btn-outline btn-xs">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
