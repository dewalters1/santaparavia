<?php
/**
 * app/Views/invitations/index.php
 * Variables: $sent (array of sent invitations)
 */
use App\Helpers\ViewHelper;
?>

<h1 class="page-title">Invite a Friend</h1>
<p class="page-intro">
    Know someone who would enjoy the game? Send them an invitation link by email.
    They will receive a registration link that ties back to your account.
</p>

<!-- ── Send invitation ───────────────────────────────────────────────────── -->
<div class="profile-section">
    <h2 class="section-title">Send New Invitation</h2>
    <form method="POST" action="/invite/send" class="profile-form" novalidate>
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
        <div class="form-group">
            <label for="email" class="form-label">Recipient Email <span class="form-required">*</span></label>
            <input type="email" id="email" name="email" class="form-input"
                   maxlength="255" autocomplete="off" required placeholder="friend@example.com">
            <p class="form-hint">An invitation email will be sent to this address with a unique registration link.</p>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Send Invitation</button>
        </div>
    </form>
</div>

<!-- ── Sent invitations ──────────────────────────────────────────────────── -->
<div class="profile-section">
    <h2 class="section-title">Sent Invitations</h2>

    <?php if (empty($sent)): ?>
        <p class="empty-state-msg">You have not sent any invitations yet.</p>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr><th>Email</th><th>Sent</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php foreach ($sent as $inv): ?>
                    <tr>
                        <td><?= h($inv['email']) ?></td>
                        <td><?= ViewHelper::timeAgo($inv['created_at']) ?></td>
                        <td>
                            <?php if ($inv['accepted_at']): ?>
                                <span class="badge badge-success badge-xs">Accepted</span>
                            <?php elseif (strtotime($inv['expires_at']) < time()): ?>
                                <span class="badge badge-neutral badge-xs">Expired</span>
                            <?php else: ?>
                                <span class="badge badge-warning badge-xs">Pending</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
