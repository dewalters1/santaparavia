<?php
/**
 * app/Views/emails/friend_request.php
 * Variables: $requester_username, $appUrl, $appName
 */
$friendsUrl = rtrim($appUrl, '/') . '/friends';
$btn = 'display:inline-block;background:#8b3a0f;color:#ffffff;text-decoration:none;'
     . 'font-size:15px;font-family:Georgia,\'Times New Roman\',serif;'
     . 'padding:14px 32px;border-radius:3px;letter-spacing:0.04em;';
?>
<p style="font-size:16px;line-height:1.6;margin:0 0 16px;">
    <strong><?= htmlspecialchars($requester_username, ENT_QUOTES, 'UTF-8') ?></strong>
    has sent you a friend request on
    <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?>.
</p>

<p style="font-size:15px;line-height:1.7;margin:0 0 24px;">
    Friends can be invited directly into games and can see each other&rsquo;s game activity.
</p>

<p style="text-align:center;margin:32px 0;">
    <a href="<?= htmlspecialchars($friendsUrl, ENT_QUOTES, 'UTF-8') ?>" style="<?= $btn ?>">
        View Friend Requests
    </a>
</p>
