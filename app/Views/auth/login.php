<?php
/**
 * app/Views/auth/login.php
 * Rendered inside layouts/auth.php
 */
?>
<h2 class="auth-card-title">Sign In</h2>

<?php if (!empty($error)): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon">✕</span>
        <span class="alert-message"><?= $error ?></span>
    </div>
<?php endif; ?>

<form method="POST" action="/login" class="auth-form" novalidate>
    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

    <div class="form-group">
        <label for="identifier" class="form-label">Username or Email</label>
        <input
            type="text"
            id="identifier"
            name="identifier"
            class="form-input"
            autocomplete="username"
            autofocus
            required
            maxlength="255"
            value="<?= h($_SESSION['_old_identifier'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="password" class="form-label">Password</label>
        <div class="input-with-toggle">
            <input
                type="password"
                id="password"
                name="password"
                class="form-input"
                autocomplete="current-password"
                required
                minlength="12"
                maxlength="255"
            >
            <button type="button" class="btn-toggle-password" aria-label="Show password"
                    data-target="password">👁</button>
        </div>
    </div>

    <?php if (!empty(TURNSTILE_SITE_KEY)): ?>
    <div class="form-group">
        <div class="cf-turnstile" data-sitekey="<?= h(TURNSTILE_SITE_KEY) ?>" data-theme="light"></div>
    </div>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block">Sign In</button>
    </div>
</form>

<?php if (!empty(TURNSTILE_SITE_KEY)): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer
        <?= defined('CSP_NONCE') ? 'nonce="'.CSP_NONCE.'"' : '' ?>></script>
<?php endif; ?>

<div class="auth-links">
    <a href="/password-reset">Forgot your password?</a>
    <span class="auth-links-sep">·</span>
    <a href="/register">Create an account</a>
</div>
