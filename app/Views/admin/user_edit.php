<?php
/**
 * app/Views/admin/user_edit.php
 */
use App\Helpers\ViewHelper;
$u = $editUser;
?>
<div class="admin-page-header">
    <h1 class="page-title">Edit User: <?= h($u['username']) ?></h1>
    <a href="/admin/users" class="btn btn-outline btn-sm">← Back to Users</a>
</div>

<div class="admin-two-col">

    <!-- ── Read-only info ────────────────────────────────────────────────── -->
    <div class="admin-card">
        <h2 class="admin-card-title">Account Details</h2>
        <dl class="def-list">
            <dt>ID</dt>          <dd><?= (int)$u['id'] ?></dd>
            <dt>Username</dt>    <dd><?= h($u['username']) ?></dd>
            <dt>Real Name</dt>   <dd><?= h($u['real_name']) ?></dd>
            <dt>Email</dt>       <dd><?= h($u['email']) ?></dd>
            <dt>Joined</dt>      <dd><?= ViewHelper::formatDate($u['created_at'], 'M j, Y H:i') ?></dd>
            <dt>Last Login</dt>  <dd><?= $u['last_login_at'] ? ViewHelper::formatDate($u['last_login_at'], 'M j, Y H:i') : '—' ?></dd>
            <dt>Verified</dt>    <dd><?= $u['email_verified_at'] ? ViewHelper::formatDate($u['email_verified_at'], 'M j, Y H:i') : 'Not verified' ?></dd>
            <dt>MFA</dt>         <dd><?= $u['mfa_enabled'] ? '✓ Enabled' : 'Disabled' ?></dd>
            <dt>Vacation</dt>    <dd><?= $u['on_vacation'] ? '🏖 On vacation' : 'No' ?></dd>
        </dl>
    </div>

    <!-- ── Editable flags ────────────────────────────────────────────────── -->
    <div class="admin-card">
        <h2 class="admin-card-title">Admin Controls</h2>

        <form method="POST" action="/admin/users/<?= (int)$u['id'] ?>/update" class="admin-form" novalidate>
            <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

            <div class="form-group">
                <label class="form-check">
                    <input type="checkbox" name="is_active" value="1" class="form-check-input"
                           <?= $u['is_active'] ? 'checked' : '' ?>>
                    <span class="form-check-label">Account Active</span>
                </label>
            </div>

            <div class="form-group">
                <label class="form-check">
                    <input type="checkbox" name="is_admin" value="1" class="form-check-input"
                           <?= $u['is_admin'] ? 'checked' : '' ?>>
                    <span class="form-check-label">Administrator</span>
                </label>
            </div>

            <?php if (!$u['email_verified_at']): ?>
                <div class="form-group">
                    <label class="form-check">
                        <input type="checkbox" name="force_verify" value="1" class="form-check-input">
                        <span class="form-check-label">Force-verify email (also activates account)</span>
                    </label>
                </div>
            <?php endif; ?>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>

        <hr class="admin-divider">

        <!-- Delete -->
        <h3 class="admin-danger-title">Danger Zone</h3>
        <?php $owned = (int)($ownedGames ?? 0); ?>
        <?php if ($owned > 0): ?>
            <p class="admin-danger-note">
                This user created <strong><?= $owned ?></strong>
                game<?= $owned === 1 ? '' : 's' ?>. Deleting the account transfers
                <?= $owned === 1 ? 'it' : 'them' ?> to you, and any seat in a game
                still in progress is handed to the computer player. Finished games
                keep their results.
            </p>
        <?php endif; ?>
        <form method="POST" action="/admin/users/<?= (int)$u['id'] ?>/delete"
              onsubmit="return confirm('Permanently delete user \'<?= h(addslashes($u['username'])) ?>\'?<?= $owned > 0 ? ' ' . $owned . ' game' . ($owned === 1 ? '' : 's') . ' will be transferred to you.' : '' ?> This cannot be undone.')">
            <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
            <button type="submit" class="btn btn-danger btn-sm">
                Delete User Permanently
            </button>
        </form>
    </div>

</div>
