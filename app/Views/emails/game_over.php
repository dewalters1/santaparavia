<?php
/**
 * app/Views/emails/game_over.php
 * Variables: $game_name, $winner_name, $winner_title, $game_id, $appUrl, $appName
 */
$historyUrl = rtrim($appUrl, '/') . '/game/' . (int)$game_id . '/history';
$btn = 'display:inline-block;background:#8b3a0f;color:#ffffff;text-decoration:none;'
     . 'font-size:15px;font-family:Georgia,\'Times New Roman\',serif;'
     . 'padding:14px 32px;border-radius:3px;letter-spacing:0.04em;';
?>
<p style="font-size:16px;line-height:1.6;margin:0 0 16px;">
    The game <strong><?= htmlspecialchars($game_name, ENT_QUOTES, 'UTF-8') ?></strong> has ended.
</p>

<p style="font-size:15px;line-height:1.7;margin:0 0 24px;">
    <strong><?= htmlspecialchars($winner_title . ' ' . $winner_name, ENT_QUOTES, 'UTF-8') ?></strong>
    has won the game and now rules supreme over the Italian city-states.
</p>

<p style="text-align:center;margin:32px 0;">
    <a href="<?= htmlspecialchars($historyUrl, ENT_QUOTES, 'UTF-8') ?>" style="<?= $btn ?>">
        View Full Game History
    </a>
</p>
