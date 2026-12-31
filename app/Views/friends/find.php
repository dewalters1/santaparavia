<?php
/**
 * app/Views/friends/find.php
 * Variables: $results (array|null), $query (string)
 */
use App\Helpers\ViewHelper;
?>

<div class="page-header-row">
    <h1 class="page-title">Find Players</h1>
    <a href="/friends" class="btn btn-outline btn-sm">← Back to Friends</a>
</div>

<div class="find-players-form">
    <form method="GET" action="/friends/find" class="search-form" novalidate>
        <div class="form-group-inline">
            <input type="text" name="q" class="form-input" placeholder="Search by username or email…"
                   value="<?= h($query ?? '') ?>" autofocus maxlength="100">
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
    </form>
</div>

<?php if (isset($results)): ?>
    <?php if (empty($results)): ?>
        <p class="empty-state-msg" style="margin-top:24px;">No players found matching "<?= h($query) ?>".</p>
    <?php else: ?>
        <div class="friend-list" style="margin-top:24px;">
            <?php foreach ($results as $u): ?>
                <div class="friend-card">
                    <div class="friend-avatar">👤</div>
                    <div class="friend-info">
                        <div class="friend-name"><?= h($u['username']) ?></div>
                        <div class="friend-meta">Member since <?= ViewHelper::formatDate($u['created_at'], 'M j, Y') ?></div>
                    </div>
                    <div class="friend-actions">
                        <?php if ($u['relationship'] === 'friend'): ?>
                            <span class="badge badge-success badge-xs">Friends</span>
                        <?php elseif ($u['relationship'] === 'pending_sent'): ?>
                            <span class="badge badge-neutral badge-xs">Request Sent</span>
                        <?php elseif ($u['relationship'] === 'pending_received'): ?>
                            <a href="/friends" class="btn btn-primary btn-xs">Accept Request</a>
                        <?php elseif ($u['relationship'] === 'blocked'): ?>
                            <span class="badge badge-danger badge-xs">Blocked</span>
                        <?php else: ?>
                            <form method="POST" action="/friends/request" class="inline-form">
                                <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <button class="btn btn-outline btn-xs">Add Friend</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
