<?php
/**
 * app/Views/emails/support_confirm.php
 * Variables: $sender_name, $category, $subject, $message, $appName, $appUrl
 */
?>
<p>Dear <?= htmlspecialchars($sender_name, ENT_QUOTES, 'UTF-8') ?>,</p>
<p>Thank you for contacting <strong><?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?></strong> support. We've received your message and will reply as soon as possible — usually within 24–48 hours.</p>
<p style="font-weight:bold;color:#3b1f08;margin-bottom:4px;">Your request summary</p>
<table style="border-collapse:collapse;width:100%;font-size:14px;margin-bottom:20px;">
    <tr>
        <td style="padding:5px 12px 5px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;width:90px;">Category</td>
        <td style="padding:5px 0;"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
        <td style="padding:5px 12px 5px 0;font-weight:bold;color:#3b1f08;white-space:nowrap;vertical-align:top;">Subject</td>
        <td style="padding:5px 0;"><?= htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
</table>
<div style="background:#f5edd6;border-left:4px solid #b8860b;padding:14px 18px;font-size:14px;line-height:1.7;white-space:pre-wrap;margin-bottom:24px;"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
<p>If you have anything to add, simply reply to this email.</p>
<p style="font-size:13px;color:#9c7d58;">— The <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?> team</p>