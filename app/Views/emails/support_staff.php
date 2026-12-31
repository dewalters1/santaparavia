<?php
/**
 * app/Views/emails/support_staff.php
 * Variables: $sender_name, $sender_email, $sender_user_id,
 *            $category, $subject, $message, $submitted_at, $user_agent,
 *            $screenshot (array|null), $appName, $appUrl
 */
$h = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<p style="margin-bottom:8px;">
    <strong>New support request received on <?= $h($appName) ?>.</strong>
</p>

<table style="border-collapse:collapse;width:100%;font-size:14px;margin-bottom:24px;">
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">From</td>
        <td style="padding:6px 0;"><?= $h($sender_name) ?>
            &lt;<?= $h($sender_email) ?>&gt;</td>
    </tr>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">User ID</td>
        <td style="padding:6px 0;"><?= $h((string)$sender_user_id) ?></td>
    </tr>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Category</td>
        <td style="padding:6px 0;"><?= $h($category) ?></td>
    </tr>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Subject</td>
        <td style="padding:6px 0;"><?= $h($subject) ?></td>
    </tr>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Submitted</td>
        <td style="padding:6px 0;"><?= $h($submitted_at) ?></td>
    </tr>
    <?php if (!empty($screenshot)): ?>
    <tr>
        <td style="padding:6px 12px 6px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Screenshot</td>
        <td style="padding:6px 0;">
            <?= $h($screenshot['original_name']) ?>
            (<?= $h((string)$screenshot['size_kb']) ?> KB &middot; <?= $h($screenshot['mime']) ?>)<br>
            <span style="font-size:12px;color:#9c7d58;">Saved as: <?= $h($screenshot['saved_name']) ?></span>
        </td>
    </tr>
    <?php endif; ?>
</table>

<hr style="border:none;border-top:1px solid #d9c99a;margin:0 0 20px;">

<p style="font-weight:bold;color:#3b1f08;margin-bottom:8px;">Message</p>
<div style="background:#f5edd6;border-left:4px solid #b8860b;padding:16px 20px;font-size:15px;line-height:1.7;white-space:pre-wrap;"><?= $h($message) ?></div>

<p style="margin-top:24px;font-size:12px;color:#9c7d58;">
    User agent: <?= $h($user_agent) ?><br>
    <?php if (!empty($screenshot)): ?>
    Screenshot saved to: <?= $h($screenshot['path']) ?><br>
    <?php endif; ?>
    Reply directly to this email to respond to the sender.
</p>
