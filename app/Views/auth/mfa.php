<?php
/**
 * app/Views/auth/mfa.php
 * Rendered inside layouts/auth.php
 * Shown when a user with MFA enabled has passed the password check.
 */
?>
<h2 class="auth-card-title">Two-Factor Authentication</h2>
<p class="auth-card-intro">Enter the 6-digit code from your authenticator app.</p>

<?php if (!empty($error)): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon">✕</span>
        <span class="alert-message"><?= h($error) ?></span>
    </div>
<?php endif; ?>

<!-- ── TOTP form ─────────────────────────────────────────────────────── -->
<form method="POST" action="/login/mfa" class="auth-form" id="mfa-form" novalidate>
    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
    <input type="hidden" name="use_backup" id="use_backup_flag" value="">

    <div class="form-group">
        <label for="code" class="form-label" id="code-label">Authenticator Code</label>
        <input
            type="text"
            id="code"
            name="code"
            class="form-input form-input-otp"
            autocomplete="one-time-code"
            inputmode="numeric"
            pattern="\d{6}"
            maxlength="6"
            autofocus
            required
            placeholder="000000"
        >
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block">Verify</button>
    </div>
</form>

<!-- ── Backup code toggle ─────────────────────────────────────────────── -->
<div class="mfa-backup-section">
    <button type="button" class="btn-link" id="toggle-backup">
        Use a backup code instead
    </button>
</div>

<div id="backup-hint" class="mfa-backup-hint" hidden>
    <p>Enter one of your 8-character backup codes below.<br>
       Each code can only be used once.</p>

    <script>
    document.getElementById('toggle-backup').addEventListener('click', function () {
        const hint    = document.getElementById('backup-hint');
        const codeInput = document.getElementById('code');
        const codeLabel = document.getElementById('code-label');
        const flag    = document.getElementById('use_backup_flag');
        const shown   = !hint.hidden;

        hint.hidden = shown;

        if (!shown) {
            // Switching to backup mode
            codeInput.pattern     = '[A-Za-z0-9\\-]{8,9}';
            codeInput.maxLength   = 9;
            codeInput.inputMode   = 'text';
            codeInput.placeholder = 'XXXX-XXXX';
            codeLabel.textContent = 'Backup Code';
            flag.value            = '1';
            this.textContent      = 'Use authenticator code instead';
        } else {
            // Switching back to TOTP mode
            codeInput.pattern     = '\\d{6}';
            codeInput.maxLength   = 6;
            codeInput.inputMode   = 'numeric';
            codeInput.placeholder = '000000';
            codeLabel.textContent = 'Authenticator Code';
            flag.value            = '';
            this.textContent      = 'Use a backup code instead';
        }

        codeInput.value = '';
        codeInput.focus();
    });
    </script>
</div>

<div class="auth-links">
    <a href="/login">← Back to Sign In</a>
</div>
