<?php
/**
 * app/Views/auth/password_reset_new.php
 * Step 2: User chooses a new password after clicking the reset link.
 */
?>
<h2 class="auth-card-title">Choose New Password</h2>
<p class="auth-card-intro">Enter a new password for your account.</p>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon">✕</span>
        <ul class="alert-list">
            <?php foreach ($errors as $err): ?>
                <li><?= h($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="/password-reset/<?= h($token) ?>" class="auth-form" novalidate>
    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

    <div class="form-group">
        <label for="password" class="form-label">
            New Password <span class="form-required">*</span>
        </label>
        <div class="input-with-toggle">
            <input
                type="password"
                id="password"
                name="password"
                class="form-input"
                autocomplete="new-password"
                required
                minlength="12"
                maxlength="255"
                autofocus
            >
            <button type="button" class="btn-toggle-password" aria-label="Show password"
                    data-target="password">👁</button>
        </div>
        <p class="form-hint">Minimum 12 characters with uppercase, lowercase, number, and special character.</p>

        <div class="password-strength">
            <div class="strength-bar">
                <div class="strength-fill" id="strength-fill"></div>
            </div>
            <span class="strength-label" id="strength-label"></span>
        </div>
    </div>

    <div class="form-group">
        <label for="password_confirm" class="form-label">
            Confirm New Password <span class="form-required">*</span>
        </label>
        <div class="input-with-toggle">
            <input
                type="password"
                id="password_confirm"
                name="password_confirm"
                class="form-input"
                autocomplete="new-password"
                required
                minlength="12"
                maxlength="255"
            >
            <button type="button" class="btn-toggle-password" aria-label="Show confirm password"
                    data-target="password_confirm">👁</button>
        </div>
        <span class="form-match-indicator" id="match-indicator" aria-live="polite"></span>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block">Set New Password</button>
    </div>
</form>

<script>
(function () {
    // Password strength
    const pw     = document.getElementById('password');
    const fill   = document.getElementById('strength-fill');
    const label  = document.getElementById('strength-label');

    pw.addEventListener('input', function () {
        const val = this.value;
        let score = 0;
        if (val.length >= 12) score++;
        if (/[A-Z]/.test(val)) score++;
        if (/[a-z]/.test(val)) score++;
        if (/[0-9]/.test(val)) score++;
        if (/[^a-zA-Z0-9]/.test(val)) score++;
        const levels = ['', 'Very Weak', 'Weak', 'Fair', 'Strong', 'Very Strong'];
        const colors = ['', '#c0392b', '#e67e22', '#f1c40f', '#27ae60', '#1a7a4c'];
        fill.style.width      = (score / 5 * 100) + '%';
        fill.style.background = colors[score] || '#ccc';
        label.textContent     = levels[score] || '';
    });

    // Match indicator
    const confirm  = document.getElementById('password_confirm');
    const matchEl  = document.getElementById('match-indicator');

    function checkMatch() {
        if (!confirm.value) { matchEl.textContent = ''; return; }
        if (pw.value === confirm.value) {
            matchEl.textContent  = '✓ Passwords match';
            matchEl.style.color  = '#27ae60';
        } else {
            matchEl.textContent  = '✕ Passwords do not match';
            matchEl.style.color  = '#c0392b';
        }
    }

    pw.addEventListener('input', checkMatch);
    confirm.addEventListener('input', checkMatch);
})();
</script>
