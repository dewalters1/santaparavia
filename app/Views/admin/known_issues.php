<?php
/**
 * app/Views/admin/known_issues.php
 * Variables: $issues (array)
 */
use App\Helpers\ViewHelper;

$severityLabels = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];
$statusLabels   = ['open' => 'Open', 'investigating' => 'Investigating', 'resolved' => 'Resolved'];
?>

<div class="admin-page-header">
    <h1 class="page-title">Known Issues</h1>
    <a href="/admin/known-issues/new" class="btn btn-primary btn-sm">+ New Issue</a>
</div>

<p style="margin-bottom:var(--sp-lg);color:var(--ink-faded);font-style:italic;">
    Issues with status <strong>Open</strong> or <strong>Investigating</strong> are shown publicly
    on the <a href="/support">Support page</a>. Resolved issues are hidden from players.
</p>

<?php if (empty($issues)): ?>
    <div class="empty-state">
        <p class="empty-state-msg">No known issues on record.</p>
        <a href="/admin/known-issues/new" class="btn btn-primary">Create First Issue</a>
    </div>
<?php else: ?>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width:40px">#</th>
                <th>Title</th>
                <th>Severity</th>
                <th>Status</th>
                <th style="width:60px">Order</th>
                <th>Created</th>
                <th>Updated</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($issues as $issue): ?>
                <tr>
                    <td><?= (int)$issue['id'] ?></td>
                    <td>
                        <strong><?= h($issue['title']) ?></strong>
                        <?php if (!empty($issue['description'])): ?>
                            <div style="font-size:.8rem;color:var(--ink-ghost);margin-top:2px;">
                                <?= h(mb_strimwidth($issue['description'], 0, 80, '…')) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge known-issue-severity--<?= h($issue['severity']) ?>">
                            <?= h($severityLabels[$issue['severity']] ?? $issue['severity']) ?>
                        </span>
                    </td>
                    <td>
                        <span class="badge known-issue-status--<?= h($issue['status']) ?>">
                            <?= h($statusLabels[$issue['status']] ?? $issue['status']) ?>
                        </span>
                    </td>
                    <td style="text-align:center"><?= (int)$issue['sort_order'] ?></td>
                    <td class="nowrap"><?= ViewHelper::timeAgo($issue['created_at']) ?></td>
                    <td class="nowrap"><?= ViewHelper::timeAgo($issue['updated_at']) ?></td>
                    <td class="nowrap">
                        <a href="/admin/known-issues/<?= (int)$issue['id'] ?>/edit"
                           class="btn btn-outline btn-xs">Edit</a>
                        <form method="POST"
                              action="/admin/known-issues/<?= (int)$issue['id'] ?>/delete"
                              class="inline-form"
                              onsubmit="return confirm('Delete this known issue?')">
                            <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                            <button class="btn btn-danger btn-xs">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
