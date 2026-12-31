<?php
/**
 * app/Views/emails/password_reset.php
 * Variables: $token, $username, $appUrl, $appName
 */
$resetUrl = rtrim($appUrl, '/') . '/password-reset/' . $token;
$btn = 'display:inline-block;background:#8b3a0f;color:#ffffff;text-decoration:none;'
     . 'font-size:15px;font-family:Georgia,\'Times New Roman\',serif;'
     . 'padding:14px 32px;border-radius:3px;letter-spacing:0.04em;';
?>
<p style="font-size:16px;line-height:1.6;margin:0 0 16px;">
    Hello <strong><?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?></strong>,
</p>

<p style="font-size:15px;line-height:1.7;margin:0 0 24px;">
    We received a request to reset the password for your
    <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?> account.
</p>

<p style="text-align:center;margin:32px 0;">
    <a href="<?= htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') ?>" style="<?= $btn ?>">
        Reset My Password
    </a>
</p>

<p style="font-size:14px;line-height:1.6;margin:0 0 12px;">
    Or copy and paste this link into your browser:
</p>
<p style="word-break:break-all;font-size:13px;color:#7a6a5a;margin:0 0 24px;">
    <?= htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') ?>
</p>

<p style="font-size:13px;color:#7a6a5a;margin:0;font-style:italic;">
    This link expires in <strong>1 hour</strong>.
    If you did not request a password reset, you can safely ignore this email &mdash;
    your password has not been changed.
</p>
