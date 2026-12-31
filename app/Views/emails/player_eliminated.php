<?php
/**
 * app/Views/emails/player_eliminated.php
 * Variables: $game_name, $game_id, $eliminated_name, $reason, $appUrl, $appName
 */
$gameUrl = rtrim($appUrl, '/') . '/game/' . (int)$game_id;
$btn = 'display:inline-block;background:#8b3a0f;color:#ffffff;text-decoration:none;'
     . 'font-size:15px;font-family:Georgia,\'Times New Roman\',serif;'
     . 'padding:14px 32px;border-radius:3px;letter-spacing:0.04em;';
?>
<p style="font-size:16px;line-height:1.6;margin:0 0 16px;">
    A player has been removed from
    <strong><?= htmlspecialchars($game_name, ENT_QUOTES, 'UTF-8') ?></strong>.
</p>

<p style="font-size:15px;line-height:1.7;margin:0 0 24px;">
    <strong><?= htmlspecialchars($eliminated_name, ENT_QUOTES, 'UTF-8') ?></strong>
    has left the game
    (reason: <?= htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') ?>).
    The game continues with the remaining players.
</p>

<p style="text-align:center;margin:32px 0;">
    <a href="<?= htmlspecialchars($gameUrl, ENT_QUOTES, 'UTF-8') ?>" style="<?= $btn ?>">
        View Game
    </a>
</p>
