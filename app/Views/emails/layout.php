<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($subject ?? '', ENT_QUOTES, 'UTF-8') ?></title>
<style>
  body   { margin:0; padding:0; background:#f0ebe0; font-family: Georgia, 'Times New Roman', serif; color:#1e130a; }
  table  { border-collapse:collapse; }
  a      { color:#8b1a1a; }
  .wrapper { width:100%; background:#f0ebe0; padding:32px 16px; }
  .card    { max-width:560px; margin:0 auto; background:#fff; border:1px solid #c8b89a;
             border-top:4px solid #8b1a1a; border-radius:6px; overflow:hidden; }
  .header  { background:#3d2810; padding:24px 32px; text-align:center; }
  .header-title { font-size:20px; color:#f4d58d; letter-spacing:.08em; margin:0; font-weight:bold; }
  .header-sub   { font-size:12px; color:#c8b89a; letter-spacing:.06em; margin:6px 0 0; }
  .body    { padding:32px; font-size:15px; line-height:1.7; }
  .body p  { margin:0 0 16px; }
  .button  {
    display:inline-block; padding:12px 28px;
    background:#8b1a1a; color:#fff !important; text-decoration:none;
    border-radius:3px; font-size:14px; letter-spacing:.06em;
    font-family: Georgia, serif; font-weight:bold;
  }
  .footer  { background:#f7f2e8; border-top:1px solid #c8b89a; padding:16px 32px;
             font-size:12px; color:#7a6a5a; text-align:center; }
  .footer a { color:#8b1a1a; }
</style>
</head>
<body>
<div class="wrapper">
  <div class="card">
    <div class="header">
      <div class="header-title"><?= htmlspecialchars($appName ?? 'Santa Paravia', ENT_QUOTES, 'UTF-8') ?></div>
      <div class="header-sub">Medieval City-State Management</div>
    </div>
    <div class="body">
      <?= $body /* rendered template HTML — already escaped by each template */ ?>
    </div>
    <div class="footer">
      You are receiving this email because you have an account at
      <a href="<?= htmlspecialchars($appUrl ?? '', ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($appUrl ?? '', ENT_QUOTES, 'UTF-8') ?></a>.<br>
      To manage your notification preferences, visit your
      <a href="<?= rtrim(htmlspecialchars($appUrl ?? '', ENT_QUOTES, 'UTF-8'), '/') ?>/profile">profile settings</a>.
    </div>
  </div>
</div>
</body>
</html>
