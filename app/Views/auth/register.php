<?php
/**
 * app/Views/auth/register.php
 * Rendered inside layouts/auth.php
 */
$old = $old ?? [];
?>
<h2 class="auth-card-title">Create Account</h2>
<p class="auth-card-intro">Join Santa Paravia and Fiumaccio and begin your rise to power.</p>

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

<form method="POST" action="/register" class="auth-form" novalidate>
    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

    <?php if (!empty($inviteToken)): ?>
        <input type="hidden" name="invite_token" value="<?= h($inviteToken) ?>">
    <?php endif; ?>

    <div class="form-group">
        <label for="username" class="form-label">
            Username <span class="form-required">*</span>
        </label>
        <input
            type="text"
            id="username"
            name="username"
            class="form-input"
            autocomplete="username"
            required
            minlength="3"
            maxlength="50"
            pattern="[a-zA-Z0-9_]+"
            value="<?= h($old['username'] ?? '') ?>"
            autofocus
        >
        <p class="form-hint">3–50 characters. Letters, numbers, and underscores only. Cannot be changed later.</p>
    </div>

    <div class="form-group">
        <label for="email" class="form-label">
            Email Address <span class="form-required">*</span>
        </label>
        <input
            type="email"
            id="email"
            name="email"
            class="form-input"
            autocomplete="email"
            required
            maxlength="255"
            value="<?= h($old['email'] ?? '') ?>"
        >
        <p class="form-hint">Used for game notifications. Cannot be changed after verification.</p>
    </div>

    <div class="form-group">
        <label for="real_name" class="form-label">
            Real Name <span class="form-required">*</span>
        </label>
        <input
            type="text"
            id="real_name"
            name="real_name"
            class="form-input"
            autocomplete="name"
            required
            minlength="2"
            maxlength="100"
            value="<?= h($old['real_name'] ?? '') ?>"
        >
        <p class="form-hint">2–100 characters. Letters and spaces only. Cannot be changed later.</p>
    </div>

    <div class="form-group">
        <label for="date_of_birth" class="form-label">
            Date of Birth <span class="form-required">*</span>
        </label>
        <input
            type="date"
            id="date_of_birth"
            name="date_of_birth"
            class="form-input"
            required
            max="<?= date('Y-m-d', strtotime('-13 years')) ?>"
            value="<?= h($old['dob'] ?? '') ?>"
        >
        <p class="form-hint">You must be at least 13 years old. Used only for account recovery.</p>
    </div>

    <div class="form-divider"></div>

    <div class="form-group">
        <label for="password" class="form-label">
            Password <span class="form-required">*</span>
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
            >
            <button type="button" class="btn-toggle-password" aria-label="Show password"
                    data-target="password">👁</button>
        </div>
        <p class="form-hint">Minimum 12 characters with uppercase, lowercase, number, and special character.</p>

        <div class="password-strength" id="password-strength" aria-live="polite">
            <div class="strength-bar">
                <div class="strength-fill" id="strength-fill"></div>
            </div>
            <span class="strength-label" id="strength-label"></span>
        </div>
    </div>

    <div class="form-group">
        <label for="password_confirm" class="form-label">
            Confirm Password <span class="form-required">*</span>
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
        <div id="password-mismatch-error" class="alert alert-error" role="alert" style="display:none; margin-top:0.5rem;">
            <span class="alert-icon">✕</span>
            <div>
                <strong>Passwords do not match.</strong>
                <p style="margin:0.25rem 0 0;">Password requirements:</p>
                <ul class="alert-list">
                    <li>At least 12 characters</li>
                    <li>At least one uppercase letter (A–Z)</li>
                    <li>At least one lowercase letter (a–z)</li>
                    <li>At least one number (0–9)</li>
                    <li>At least one special character (e.g. !@#$%^&amp;*)</li>
                </ul>
            </div>
        </div>
    </div>

    <?php if (!empty(TURNSTILE_SITE_KEY)): ?>
    <div class="form-group">
        <div class="cf-turnstile" data-sitekey="<?= h(TURNSTILE_SITE_KEY) ?>" data-theme="light"></div>
    </div>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block">Create Account</button>
    </div>

    <p class="form-legal">
        By creating an account you agree that this is a fan project based on the original
        Santa Paravia and Fiumaccio game &copy; 1978, 2000 George Blank.
    </p>
</form>

<div class="auth-links">
    <span>Already have an account?</span>
    <a href="/login">Sign in</a>
</div>

<?php if (!empty(TURNSTILE_SITE_KEY)): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer
        <?= defined('CSP_NONCE') ? 'nonce="'.CSP_NONCE.'"' : '' ?>></script>
<?php endif; ?>

<script<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
// Client-side password strength indicator
(function () {
    const pw     = document.getElementById('password');
    const fill   = document.getElementById('strength-fill');
    const label  = document.getElementById('strength-label');
    if (!pw || !fill || !label) return;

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
        const pct    = (score / 5) * 100;

        fill.style.width     = pct + '%';
        fill.style.background = colors[score] || '#ccc';
        label.textContent    = levels[score] || '';
    });
})();

// Client-side password confirmation mismatch indicator
(function () {
    const pw      = document.getElementById('password');
    const confirm = document.getElementById('password_confirm');
    const error   = document.getElementById('password-mismatch-error');
    if (!pw || !confirm || !error) return;

    function checkMatch() {
        if (confirm.value.length === 0) {
            error.style.display = 'none';
            return;
        }
        if (pw.value !== confirm.value) {
            error.style.display = 'flex';
        } else {
            error.style.display = 'none';
        }
    }

    confirm.addEventListener('input', checkMatch);
    pw.addEventListener('input', checkMatch);
})();
</script>
