<?php
/**
 * app/Views/admin/email_queue.php
 */
use App\Helpers\ViewHelper;
?>
<h1 class="page-title">Email Queue</h1>

<!-- ── Status filter tabs ────────────────────────────────────────────────── -->
<div class="tab-bar">
    <?php foreach ([''=>'All', 'pending'=>'Pending', 'sent'=>'Sent', 'failed'=>'Failed'] as $val => $label): ?>
        <a href="/admin/email-queue<?= $val ? '?status='.$val : '' ?>"
           class="tab <?= ($status ?? '') === $val ? 'tab-active' : '' ?>">
            <?= $label ?>
        </a>
    <?php endforeach; ?>
</div>

<p class="admin-result-count"><?= ViewHelper::number($total) ?> item(s)</p>

<table class="data-table data-table-sm">
    <thead>
        <tr><th>ID</th><th>To</th><th>Subject</th><th>Status</th><th>Attempts</th><th>Scheduled</th><th>Sent</th><th>Actions</th></tr>
    </thead>
    <tbody>
        <?php foreach ($items as $item): ?>
            <tr>
                <td><?= (int)$item['id'] ?></td>
                <td><?= h($item['to_email']) ?></td>
                <td><?= h(ViewHelper::truncate($item['subject'], 40)) ?></td>
                <td>
                    <?php
                    $badgeClass = match($item['status']) {
                        'sent'    => 'badge-success',
                        'failed'  => 'badge-danger',
                        'pending' => 'badge-warning',
                        default   => 'badge-neutral',
                    };
                    ?>
                    <span class="badge <?= $badgeClass ?> badge-xs"><?= h($item['status']) ?></span>
                </td>
                <td><?= (int)$item['attempts'] ?></td>
                <td class="nowrap"><?= ViewHelper::formatDate($item['scheduled_at'], 'M j H:i') ?></td>
                <td class="nowrap"><?= $item['sent_at'] ? ViewHelper::formatDate($item['sent_at'], 'M j H:i') : '—' ?></td>
                <td>
                    <?php if ($item['status'] !== 'sent'): ?>
                        <form method="POST" action="/admin/email-queue/<?= (int)$item['id'] ?>/retry" class="inline-form">
                            <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                            <button class="btn btn-outline btn-xs">Retry</button>
                        </form>
                    <?php endif; ?>
                    <form method="POST" action="/admin/email-queue/<?= (int)$item['id'] ?>/delete" class="inline-form"
                          onsubmit="return confirm('Delete email #<?= (int)$item['id'] ?>?')">
                        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                        <button class="btn btn-danger btn-xs">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<?php require BASE_PATH . '/app/Views/partials/pagination.php'; ?>
