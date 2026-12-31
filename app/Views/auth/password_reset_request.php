<?php
/**
 * app/Views/auth/password_reset_request.php
 * Step 1: User enters email + DOB to request a reset link.
 */
?>
<h2 class="auth-card-title">Reset Password</h2>
<p class="auth-card-intro">
    Enter the email address and date of birth on your account.<br>
    We will send you a link to choose a new password.
</p>

<?php if (!empty($success)): ?>
    <div class="alert alert-success" role="alert">
        <span class="alert-icon">✓</span>
        <span class="alert-message"><?= h($success) ?></span>
    </div>
    <div class="auth-links">
        <a href="/login">← Back to Sign In</a>
    </div>

<?php else: ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert">
            <span class="alert-icon">✕</span>
            <span class="alert-message"><?= h($error) ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="/password-reset" class="auth-form" novalidate>
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

        <div class="form-group">
            <label for="email" class="form-label">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                class="form-input"
                autocomplete="email"
                required
                maxlength="255"
            >
        </div>

        <div class="form-group">
            <label for="date_of_birth" class="form-label">Date of Birth</label>
            <input
                type="date"
                id="date_of_birth"
                name="date_of_birth"
                class="form-input"
                required
            >
            <p class="form-hint">Must match the date of birth used when you registered.</p>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
        </div>
    </form>

    <div class="auth-links">
        <a href="/login">← Back to Sign In</a>
    </div>

<?php endif; ?>
