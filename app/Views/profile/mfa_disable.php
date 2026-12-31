<?php
/**
 * app/Views/profile/mfa_disable.php
 * Requires current password + TOTP code to disable MFA.
 */
?>

<h1 class="page-title">Disable Two-Factor Authentication</h1>

<div class="alert alert-warning">
    <span class="alert-icon">⚠</span>
    <span class="alert-message">
        Disabling two-factor authentication will make your account less secure.
        Only proceed if you are sure.
    </span>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <span class="alert-icon">✕</span>
        <ul class="alert-list">
            <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="profile-card">
    <form method="POST" action="/profile/mfa/disable" class="profile-form" novalidate>
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

        <div class="form-group">
            <label for="password" class="form-label">
                Current Password <span class="form-required">*</span>
            </label>
            <input
                type="password"
                id="password"
                name="password"
                class="form-input"
                autocomplete="current-password"
                required
                autofocus
            >
        </div>

        <div class="form-group">
            <label for="code" class="form-label">
                Authenticator Code <span class="form-required">*</span>
            </label>
            <input
                type="text"
                id="code"
                name="code"
                class="form-input form-input-otp"
                inputmode="numeric"
                pattern="\d{6}"
                maxlength="6"
                autocomplete="one-time-code"
                placeholder="000000"
                required
            >
            <p class="form-hint">Enter the current 6-digit code from your authenticator app.</p>
        </div>

        <div class="form-actions">
            <a href="/profile" class="btn btn-outline">Cancel</a>
            <button type="submit" class="btn btn-danger">Disable Two-Factor Authentication</button>
        </div>
    </form>
</div>
