<?php
/**
 * app/Views/emails/auto_added.php
 * Variables: $game_id, $game_name, $appUrl, $appName
 */
$gameUrl = rtrim($appUrl, '/') . '/game/' . (int)$game_id;
$btn = 'display:inline-block;background:#8b3a0f;color:#ffffff;text-decoration:none;'
     . 'font-size:15px;font-family:Georgia,\'Times New Roman\',serif;'
     . 'padding:14px 32px;border-radius:3px;letter-spacing:0.04em;';
?>
<p style="font-size:16px;line-height:1.6;margin:0 0 16px;">
    You have been automatically added to a new game!
</p>

<p style="font-size:15px;line-height:1.7;margin:0 0 24px;">
    A player who had &ldquo;auto-add&rdquo; enabled has included you in
    <strong><?= htmlspecialchars($game_name, ENT_QUOTES, 'UTF-8') ?></strong>.
    The game is now active and waiting for your turn.
</p>

<p style="text-align:center;margin:32px 0;">
    <a href="<?= htmlspecialchars($gameUrl, ENT_QUOTES, 'UTF-8') ?>" style="<?= $btn ?>">
        View Game
    </a>
</p>

<p style="font-size:13px;color:#7a6a5a;margin:24px 0 0;font-style:italic;">
    To disable automatic game additions, visit your
    <a href="<?= rtrim(htmlspecialchars($appUrl, ENT_QUOTES, 'UTF-8'), '/') ?>/profile"
       style="color:#8b3a0f;">profile preferences</a>.
</p>
