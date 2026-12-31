<?php
/**
 * app/Views/auth/resend_verification.php
 * Allows unverified users to request a fresh verification email.
 */
?>
<h2 class="auth-card-title">Resend Verification</h2>
<p class="auth-card-intro">
    Enter the email address you registered with and we will send you
    a fresh verification link.
</p>

<form method="POST" action="/resend-verification" class="auth-form">
    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

    <div class="form-group">
        <label for="email" class="form-label">
            Email Address <span class="form-required">*</span>
        </label>
        <input
            type="email"
            id="email"
            name="email"
            class="form-input"
            value="<?= h($email ?? '') ?>"
            required
            autofocus
            autocomplete="email"
            placeholder="your@email.com"
        >
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block">
            Send Verification Link
        </button>
    </div>
</form>

<div class="auth-links">
    <a href="/login">Sign In</a>
    <span class="auth-links-sep">·</span>
    <a href="/register">Register</a>
</div>
