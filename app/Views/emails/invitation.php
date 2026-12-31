<?php
/**
 * app/Views/emails/invitation.php
 * Variables: $sender_username, $token, $appUrl, $appName
 */
$registerUrl = rtrim($appUrl, '/') . '/register?invite=' . urlencode($token);
$h   = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$btn = 'display:inline-block;background:#8b3a0f;color:#ffffff;text-decoration:none;'
     . 'font-size:15px;font-family:Georgia,\'Times New Roman\',serif;'
     . 'padding:14px 32px;border-radius:3px;letter-spacing:0.04em;';

$footerText = 'You received this invitation because a ' . $h($appName) . ' player shared your email address. '
            . 'If you were not expecting this, you can safely ignore it &mdash; no account will be created without your action.';
?>
<p style="font-size:16px;line-height:1.6;margin:0 0 16px;">
    <strong><?= $h($sender_username) ?></strong>
    has invited you to join
    <strong><?= $h($appName) ?></strong>,
    a no-cost multiplayer medieval city-state management game.
</p>

<p style="font-size:15px;line-height:1.7;margin:0 0 24px;">
    Rule your own Italian city-state, manage grain and taxes, build markets and cathedrals,
    and rise from humble Sir to King in this turn-based strategy game for 1&ndash;6 players.
</p>

<p style="text-align:center;margin:32px 0;">
    <a href="<?= $h($registerUrl) ?>" style="<?= $btn ?>">
        Accept Invitation &amp; Register
    </a>
</p>

<p style="font-size:13px;color:#7a6a5a;margin:24px 0 0;font-style:italic;">
    This invitation expires in 7 days. If you were not expecting this email, you can safely ignore it.
</p>
