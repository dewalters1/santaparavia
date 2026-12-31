<?php
/**
 * app/Views/auth/register_confirm.php
 * Shown after successful registration – prompts user to check email.
 */
?>
<div class="auth-confirm">
    <div class="auth-confirm-icon">✉</div>
    <h2 class="auth-card-title">Check Your Email</h2>
    <p class="auth-confirm-msg">
        We sent a verification link to <strong><?= h($email) ?></strong>.<br>
        Click the link in the email to activate your account.
    </p>
    <p class="auth-confirm-hint">
        The link expires in <strong>24 hours</strong>.<br>
        Check your spam or junk folder if it does not appear.
    </p>
</div>

<div class="fleuron"></div>

<p style="text-align:center; font-size:.9rem; font-style:italic; color: var(--ink-faded);">
    Did not receive it?
    <a href="/resend-verification">Resend the verification email</a>.
</p>
