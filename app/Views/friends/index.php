<?php
/**
 * app/Views/friends/index.php
 * Variables: $friends, $pendingReceived, $pendingSent, $query, $results, $showSearch
 */
use App\Helpers\ViewHelper;
$showSearch = !empty($showSearch) || !empty($query);
?>

<div class="page-header-row">
    <h1 class="page-title">Friends</h1>
    <button class="btn btn-primary btn-sm" id="btn-toggle-search">&#128270; Find Players</button>
</div>

<!-- ── Find Players Search Panel ─────────────────────────────────────────── -->
<section class="dashboard-section <?= $showSearch ? '' : 'find-panel-hidden' ?>" id="find-players-panel">
    <h2 class="section-title">Find Players</h2>
    <form method="GET" action="/friends/find" class="search-form">
        <div class="search-row">
            <input type="text" name="q" value="<?= h($query ?? '') ?>"
                   placeholder="Search by username&hellip;" class="search-input" autofocus>
            <button type="submit" class="btn btn-primary">Search</button>
            <?php if (!empty($query)): ?>
                <a href="/friends" class="btn btn-outline">Clear</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if (!empty($query)): ?>
        <div class="search-results" style="margin-top:1rem">
            <?php if (empty($results)): ?>
                <p class="empty-state-msg">No players found matching &ldquo;<?= h($query) ?>&rdquo;.</p>
            <?php else: ?>
                <div class="friend-list">
                    <?php foreach ($results as $r): ?>
                        <div class="friend-card">
                            <div class="friend-avatar">&#128100;</div>
                            <div class="friend-info">
                                <div class="friend-name"><?= h($r['username']) ?></div>
                            </div>
                            <div class="friend-actions">
                                <form method="POST" action="/friends/request" class="inline-form">
                                    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                                    <input type="hidden" name="target_id" value="<?= (int)$r['id'] ?>">
                                    <button class="btn btn-primary btn-xs">Add Friend</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ── Incoming Requests ─────────────────────────────────────────────────── -->
<?php if (!empty($pendingReceived)): ?>
<section class="dashboard-section">
    <h2 class="section-title">
        Pending Requests
        <span class="badge badge-danger"><?= count($pendingReceived) ?></span>
    </h2>
    <div class="friend-list">
        <?php foreach ($pendingReceived as $f): ?>
            <div class="friend-card friend-card--pending">
                <div class="friend-avatar">&#128100;</div>
                <div class="friend-info">
                    <div class="friend-name"><?= h($f['username'] ?? $f['requester_username'] ?? '?') ?></div>
                    <div class="friend-meta">Sent <?= ViewHelper::timeAgo($f['created_at']) ?></div>
                </div>
                <div class="friend-actions">
                    <form method="POST" action="/friends/<?= (int)$f['id'] ?>/accept" class="inline-form">
                        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                        <button class="btn btn-primary btn-xs">Accept</button>
                    </form>
                    <form method="POST" action="/friends/<?= (int)$f['id'] ?>/decline" class="inline-form">
                        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                        <button class="btn btn-outline btn-xs">Decline</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ── Friends List ──────────────────────────────────────────────────────── -->
<section class="dashboard-section">
    <h2 class="section-title">My Friends (<?= count($friends) ?>)</h2>

    <?php if (empty($friends)): ?>
        <div class="empty-state">
            <p class="empty-state-msg">You have no friends yet. Use &ldquo;Find Players&rdquo; to add some!</p>
        </div>
    <?php else: ?>
        <div class="friend-list">
            <?php foreach ($friends as $f): ?>
                <div class="friend-card">
                    <div class="friend-avatar">&#128100;</div>
                    <div class="friend-info">
                        <div class="friend-name"><?= h($f['friend_username']) ?></div>
                        <div class="friend-meta">Friends since <?= ViewHelper::formatDate($f['updated_at'] ?? $f['created_at'], 'M j, Y') ?></div>
                    </div>
                    <div class="friend-actions">
                        <form method="POST" action="/friends/<?= (int)$f['id'] ?>/remove" class="inline-form"
                              onsubmit="return confirm('Remove <?= h(addslashes($f['friend_username'] ?? '')) ?> from your friends?')">
                            <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                            <button class="btn btn-outline btn-xs">Remove</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ── Sent Requests ─────────────────────────────────────────────────────── -->
<?php if (!empty($pendingSent)): ?>
<section class="dashboard-section">
    <h2 class="section-title">Sent Requests <span class="badge badge-neutral"><?= count($pendingSent) ?></span></h2>
    <div class="friend-list">
        <?php foreach ($pendingSent as $f): ?>
            <div class="friend-card friend-card--sent">
                <div class="friend-avatar">&#128100;</div>
                <div class="friend-info">
                    <div class="friend-name"><?= h($f['username']) ?></div>
                    <div class="friend-meta">Sent <?= ViewHelper::timeAgo($f['created_at']) ?></div>
                </div>
                <div class="friend-actions">
                    <span class="badge badge-neutral badge-xs">Awaiting response</span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<script<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
(function(){
    var btn   = document.getElementById('btn-toggle-search');
    var panel = document.getElementById('find-players-panel');
    if (!btn || !panel) return;
    btn.addEventListener('click', function() {
        var hidden = panel.classList.toggle('find-panel-hidden');
        if (!hidden) {
            var inp = panel.querySelector('input[name="q"]');
            if (inp) inp.focus();
        }
    });
})();
</script>
