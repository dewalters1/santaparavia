<?php
/**
 * app/Views/admin/users.php
 */
use App\Helpers\ViewHelper;
?>
<div class="admin-page-header">
    <h1 class="page-title">User Management</h1>
</div>

<!-- ── Search ────────────────────────────────────────────────────────────── -->
<form method="GET" action="/admin/users" class="admin-search-form">
    <div class="search-row">
        <input type="text" name="q" class="form-input" placeholder="Search username, email, or name…"
               value="<?= h($query) ?>" autofocus>
        <button type="submit" class="btn btn-primary">Search</button>
        <?php if ($query): ?>
            <a href="/admin/users" class="btn btn-outline">Clear</a>
        <?php endif; ?>
    </div>
</form>

<p class="admin-result-count">
    <?= ViewHelper::number($pagination['totalItems']) ?> user(s)<?= $query ? ' matching "' . h($query) . '"' : '' ?>
</p>

<!-- ── Users table ───────────────────────────────────────────────────────── -->
<table class="data-table">
    <thead>
        <tr>
            <th>ID</th><th>Username</th><th>Email</th><th>Status</th>
            <th>Admin</th><th>Verified</th><th>Last Login</th><th>Joined</th><th></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= (int)$u['id'] ?></td>
                <td><strong><?= h($u['username']) ?></strong></td>
                <td><?= h($u['email']) ?></td>
                <td>
                    <?php if ($u['is_active']): ?>
                        <span class="badge badge-success badge-xs">Active</span>
                    <?php else: ?>
                        <span class="badge badge-danger badge-xs">Inactive</span>
                    <?php endif; ?>
                </td>
                <td><?= $u['is_admin'] ? '<span class="badge badge-warning badge-xs">Admin</span>' : '—' ?></td>
                <td><?= $u['email_verified_at'] ? '<span class="badge badge-success badge-xs">Yes</span>' : '<span class="badge badge-neutral badge-xs">No</span>' ?></td>
                <td><?= $u['last_login_at'] ? ViewHelper::timeAgo($u['last_login_at']) : '—' ?></td>
                <td><?= ViewHelper::formatDate($u['created_at'], 'M j, Y') ?></td>
                <td>
                    <a href="/admin/users/<?= (int)$u['id'] ?>/edit" class="btn btn-outline btn-xs">Edit</a>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<?php require BASE_PATH . '/app/Views/partials/pagination.php'; ?>
