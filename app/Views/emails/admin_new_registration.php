<?php
/**
 * app/Views/emails/admin_new_registration.php
 *
 * Variables: $username, $email, $realName, $userId, $registeredAt,
 *            $appName, $appUrl
 */
$h = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<p style="margin-bottom:8px;"><strong>A new player has registered on <?= $h($appName) ?>.</strong></p>
<table style="border-collapse:collapse;width:100%;font-size:14px;margin-bottom:24px;">
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Username</td>
        <td style="padding:6px 0;"><?= $h($username) ?></td>
    </tr>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Email</td>
        <td style="padding:6px 0;"><?= $h($email) ?></td>
    </tr>
    <?php if (!empty($realName)): ?>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Real Name</td>
        <td style="padding:6px 0;"><?= $h($realName) ?></td>
    </tr>
    <?php endif; ?>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">User ID</td>
        <td style="padding:6px 0;">#<?= (int)$userId ?></td>
    </tr>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Registered</td>
        <td style="padding:6px 0;"><?= $h($registeredAt) ?></td>
    </tr>
</table>
<p style="margin-top:8px;"><a href="<?= $h($appUrl) ?>/admin/users" style="display:inline-block;padding:10px 20px;background:#7a3b1e;color:#f5edd6; text-decoration:none;border-radius:4px;font-size:14px;">View in Admin Panel</a></p>
<p style="margin-top:24px;font-size:12px;color:#9c7d58;">You are receiving this because you are an administrator of <?= $h($appName) ?>.<br>This notification can be disabled under Admin → Game Settings.</p>