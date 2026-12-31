<?php
/**
 * app/Views/profile/index.php
 * Rendered inside layouts/main.php
 *
 * Variables:
 *   $user   array  Full users row
 */
use App\Helpers\ViewHelper;
?>

<h1 class="page-title">Your Profile</h1>

<!-- ── Account Info (read-only) ─────────────────────────────────────────── -->
<section class="profile-section">
    <h2 class="section-title">Account Information</h2>
    <div class="profile-info-grid">
        <div class="profile-info-row">
            <span class="profile-info-label">Username</span>
            <span class="profile-info-value"><?= h($user['username']) ?></span>
        </div>
        <div class="profile-info-row">
            <span class="profile-info-label">Real Name</span>
            <span class="profile-info-value"><?= h($user['real_name']) ?></span>
        </div>
        <div class="profile-info-row">
            <span class="profile-info-label">Primary Email</span>
            <span class="profile-info-value">
                <?= h($user['email']) ?>
                <?php if ($user['email_verified_at']): ?>
                    <span class="badge badge-success badge-xs">Verified</span>
                <?php else: ?>
                    <span class="badge badge-danger badge-xs">Unverified</span>
                <?php endif; ?>
            </span>
        </div>
        <div class="profile-info-row">
            <span class="profile-info-label">Member Since</span>
            <span class="profile-info-value"><?= ViewHelper::formatDate($user['created_at'], 'F j, Y') ?></span>
        </div>
        <div class="profile-info-row">
            <span class="profile-info-label">Last Login</span>
            <span class="profile-info-value"><?= ViewHelper::timeAgo($user['last_login_at']) ?></span>
        </div>
    </div>
    <p class="profile-immutable-note">Username and real name cannot be changed after registration.</p>
</section>

<!-- ── Preferences ──────────────────────────────────────────────────────── -->
<section class="profile-section">
    <h2 class="section-title">Preferences</h2>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <span class="alert-icon">✕</span>
            <ul class="alert-list">
                <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/profile/edit" class="profile-form" novalidate>
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

        <div class="form-group">
            <label for="email_secondary" class="form-label">Secondary / Notification Email</label>
            <input
                type="email"
                id="email_secondary"
                name="email_secondary"
                class="form-input"
                maxlength="255"
                value="<?= h($user['email_secondary'] ?? '') ?>"
                autocomplete="email"
            >
            <p class="form-hint">Optional. If set, game notifications will go here instead of your primary email.</p>
        </div>

        <div class="form-group">
            <label for="email_notify_freq" class="form-label">Email Notification Frequency</label>
            <select id="email_notify_freq" name="email_notify_freq" class="form-input">
                <?php
                $freqs = [
                    'immediate' => 'Immediate (as events happen)',
                    'daily'     => 'Daily Digest (08:00 UTC)',
                    'weekly'    => 'Weekly Digest (Sundays)',
                    'never'     => 'Never',
                ];
                foreach ($freqs as $val => $label):
                    $sel = ($user['email_notify_freq'] ?? 'immediate') === $val ? 'selected' : '';
                ?>
                    <option value="<?= $val ?>" <?= $sel ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label class="form-check">
                <input
                    type="checkbox"
                    name="auto_add_to_games"
                    value="1"
                    class="form-check-input"
                    <?= !empty($user['auto_add_to_games']) ? 'checked' : '' ?>
                >
                <span class="form-check-label">
                    Allow game creators to auto-add me to games
                </span>
            </label>
            <p class="form-hint">When enabled, other players can fill empty game slots with your account automatically.</p>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Preferences</button>
        </div>
    </form>
</section>

<!-- ── Vacation Mode ────────────────────────────────────────────────────── -->
<section class="profile-section">
    <h2 class="section-title">Vacation Mode</h2>

    <?php if ($user['on_vacation']): ?>
        <div class="vacation-status vacation-status--active">
            <p>
                🏖 Vacation mode is <strong>active</strong>
                (since <?= ViewHelper::timeAgo($user['vacation_since']) ?>).
                Your turn deadlines are currently suspended.
            </p>
        </div>
    <?php else: ?>
        <div class="vacation-status">
            <p>Vacation mode is <strong>off</strong>. Turn deadlines apply normally.</p>
        </div>
    <?php endif; ?>

    <form method="POST" action="/profile/vacation" class="profile-form-inline">
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
        <button type="submit" class="btn <?= $user['on_vacation'] ? 'btn-warning' : 'btn-outline' ?>">
            <?= $user['on_vacation'] ? 'Disable Vacation Mode' : 'Enable Vacation Mode' ?>
        </button>
    </form>

    <p class="form-hint">
        While on vacation, you will not be eliminated for missing turn deadlines.
        Please disable vacation mode when you return.
    </p>
</section>

<!-- ── Two-Factor Authentication ────────────────────────────────────────── -->
<section class="profile-section">
    <h2 class="section-title">Two-Factor Authentication</h2>

    <?php if ($user['mfa_enabled']): ?>
        <div class="mfa-status mfa-status--enabled">
            <span class="mfa-status-icon">🔐</span>
            <div>
                <strong>MFA is enabled.</strong>
                <p>Your account is protected by an authenticator app.</p>
            </div>
        </div>
        <div class="mfa-actions">
            <form method="POST" action="/profile/mfa/backup-codes/regenerate"
                  class="profile-form-inline" id="regen-backup-form">
                <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                <label for="regen_password" class="form-label form-label-inline">Password:</label>
                <input type="password" id="regen_password" name="password"
                       class="form-input form-input-sm" required autocomplete="current-password">
                <button type="submit" class="btn btn-outline btn-sm">Regenerate Backup Codes</button>
            </form>
            <a href="/profile/mfa/disable" class="btn btn-danger btn-sm">Disable MFA</a>
        </div>

    <?php else: ?>
        <div class="mfa-status mfa-status--disabled">
            <span class="mfa-status-icon">🔓</span>
            <div>
                <strong>MFA is not enabled.</strong>
                <p>Add an extra layer of security to your account.</p>
            </div>
        </div>
        <a href="/profile/mfa/setup" class="btn btn-primary btn-sm">Enable Two-Factor Auth</a>
    <?php endif; ?>
</section>
