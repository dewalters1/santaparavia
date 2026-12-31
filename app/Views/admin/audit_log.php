<?php
/**
 * app/Views/admin/audit_log.php
 */
use App\Helpers\ViewHelper;
?>
<h1 class="page-title">Audit Log</h1>

<!-- ── Filters ───────────────────────────────────────────────────────────── -->
<form method="GET" action="/admin/audit-log" class="admin-filter-form">
    <div class="filter-row">
        <input type="text"   name="action"    class="form-input form-input-sm" placeholder="Action…"     value="<?= h($filters['action']     ?? '') ?>">
        <input type="number" name="user_id"   class="form-input form-input-xs" placeholder="User ID"     value="<?= h($filters['user_id']    ?? '') ?>">
        <input type="text"   name="ip"        class="form-input form-input-sm" placeholder="IP Address…" value="<?= h($filters['ip_address']  ?? '') ?>">
        <input type="date"   name="date_from" class="form-input form-input-sm" value="<?= h($filters['date_from'] ?? '') ?>">
        <input type="date"   name="date_to"   class="form-input form-input-sm" value="<?= h($filters['date_to']   ?? '') ?>">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="/admin/audit-log" class="btn btn-outline btn-sm">Reset</a>
    </div>
</form>

<p class="admin-result-count"><?= ViewHelper::number($total) ?> entries</p>

<table class="data-table data-table-sm">
    <thead>
        <tr><th>Time</th><th>User</th><th>Action</th><th>Target</th><th>IP</th><th>Metadata</th></tr>
    </thead>
    <tbody>
        <?php foreach ($entries as $e): ?>
            <tr>
                <td class="nowrap"><?= ViewHelper::formatDate($e['created_at'], 'M j H:i:s') ?></td>
                <td>
                    <?php if ($e['user_id']): ?>
                        <a href="/admin/users/<?= (int)$e['user_id'] ?>/edit"><?= h($e['username'] ?? $e['user_id']) ?></a>
                    <?php else: ?>
                        <span class="text-muted">system</span>
                    <?php endif; ?>
                </td>
                <td><code class="action-code"><?= h($e['action']) ?></code></td>
                <td><?= $e['target_type'] ? h($e['target_type'] . ' #' . $e['target_id']) : '—' ?></td>
                <td class="nowrap"><?= h($e['ip_address'] ?? '—') ?></td>
                <td>
                    <?php if ($e['metadata']): ?>
                        <details class="meta-details">
                            <summary>View</summary>
                            <pre class="meta-pre"><?= h(json_encode(json_decode($e['metadata'], true), JSON_PRETTY_PRINT)) ?></pre>
                        </details>
                    <?php else: ?>—<?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<?php require BASE_PATH . '/app/Views/partials/pagination.php'; ?>
