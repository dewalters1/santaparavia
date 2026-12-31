<?php
/**
 * app/Views/admin/maintenance.php
 */
use App\Helpers\ViewHelper;
?>
<h1 class="page-title">Maintenance</h1>

<!-- ── Stuck Games ───────────────────────────────────────────────────────── -->
<section class="admin-section">
    <h2 class="section-title">
        Stuck Games
        <?php if (!empty($stuckGames)): ?>
            <span class="badge badge-danger"><?= count($stuckGames) ?></span>
        <?php endif; ?>
    </h2>
    <?php if (empty($stuckGames)): ?>
        <p class="empty-state-msg">✓ No stuck games.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>ID</th><th>Name</th><th>Status</th><th>Current Slot</th><th>Updated</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($stuckGames as $g): ?>
                    <tr>
                        <td><?= (int)$g['id'] ?></td>
                        <td><?= h($g['name']) ?></td>
                        <td><?= h($g['status']) ?></td>
                        <td><?= (int)$g['current_player_slot'] ?></td>
                        <td><?= ViewHelper::timeAgo($g['updated_at']) ?></td>
                        <td>
                            <form method="POST" action="/admin/maintenance/game/<?= (int)$g['id'] ?>/repair" class="inline-form">
                                <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                                <input type="hidden" name="action" value="advance">
                                <button class="btn btn-warning btn-xs">Advance Turn</button>
                            </form>
                            <form method="POST" action="/admin/maintenance/game/<?= (int)$g['id'] ?>/repair" class="inline-form"
                                  onsubmit="return confirm('Abandon game #<?= (int)$g['id'] ?>?')">
                                <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                                <input type="hidden" name="action" value="abandon">
                                <button class="btn btn-danger btn-xs">Abandon</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<!-- ── Abandoned Games ───────────────────────────────────────────────────── -->
<section class="admin-section">
    <h2 class="section-title">
        Inactive Games (90+ days)
        <?php if (!empty($abandonedGames)): ?>
            <span class="badge badge-warning"><?= count($abandonedGames) ?></span>
        <?php endif; ?>
    </h2>
    <?php if (empty($abandonedGames)): ?>
        <p class="empty-state-msg">✓ No inactive games.</p>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>ID</th><th>Name</th><th>Year</th><th>Last Activity</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($abandonedGames as $g): ?>
                    <tr>
                        <td><?= (int)$g['id'] ?></td>
                        <td><?= h($g['name']) ?></td>
                        <td><?= (int)$g['current_year'] ?></td>
                        <td><?= ViewHelper::timeAgo($g['turn_started_at']) ?></td>
                        <td>
                            <form method="POST" action="/admin/maintenance/game/<?= (int)$g['id'] ?>/repair" class="inline-form"
                                  onsubmit="return confirm('Abandon game #<?= (int)$g['id'] ?>?')">
                                <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                                <input type="hidden" name="action" value="abandon">
                                <button class="btn btn-danger btn-xs">Abandon</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<!-- ── Delete Old Games ──────────────────────────────────────────────────── -->
<section class="admin-section">
    <h2 class="section-title">Delete Old Completed Games</h2>
    <p>Delete all completed or abandoned games older than a specified number of days.</p>

    <?php if (!empty($oldGames)): ?>
        <p class="admin-danger-note">
            <?= count($oldGames) ?> game(s) are over 365 days old and eligible for deletion.
        </p>
    <?php endif; ?>

    <form method="POST" action="/admin/maintenance/delete-old-games" class="admin-form-inline"
          onsubmit="return confirm('Permanently delete completed/abandoned games? This cannot be undone.')">
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
        <label for="days" class="form-label-inline">Delete games completed more than</label>
        <input type="number" id="days" name="days" class="form-input form-input-xs" min="30" value="365">
        <label class="form-label-inline">days ago.</label>
        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
    </form>
</section>
