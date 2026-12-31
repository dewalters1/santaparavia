<?php
/**
 * app/Views/emails/your_turn.php
 * Variables: $game_id, $game_name, $player_name, $appUrl, $appName
 */
$gameUrl = rtrim($appUrl, '/') . '/game/' . (int)$game_id;
?>
<p style="font-size:16px;line-height:1.6;margin:0 0 16px;">
    It is your turn in <strong><?= htmlspecialchars($game_name, ENT_QUOTES, 'UTF-8') ?></strong>!
</p>

<p style="font-size:15px;line-height:1.7;margin:0 0 24px;">
    <?= htmlspecialchars($player_name, ENT_QUOTES, 'UTF-8') ?> awaits your command.
    Tend to your grain stores, set your tax rates, and keep your people from starving.
</p>

<p style="text-align:center;margin:32px 0;">
    <a href="<?= htmlspecialchars($gameUrl, ENT_QUOTES, 'UTF-8') ?>"
       style="display:inline-block;background:#8b3a0f;color:#ffffff;text-decoration:none;
              font-size:15px;font-family:Georgia,'Times New Roman',serif;
              padding:14px 32px;border-radius:3px;letter-spacing:0.04em;">
        Take Your Turn
    </a>
</p>

<p style="font-size:13px;color:#7a6a5a;margin:24px 0 0;font-style:italic;">
    If you do not take your turn within the allotted time, you may be removed from the game.
</p>
