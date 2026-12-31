<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Forbidden – <?= defined('APP_NAME') ? htmlspecialchars(APP_NAME) : 'Santa Paravia' ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Georgia, serif; background: #f4f0e8; color: #2c1810;
               display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .error-card { background: #fff; border: 1px solid #c8b89a; border-radius: 4px;
                      padding: 48px 56px; max-width: 520px; text-align: center; }
        .error-code  { font-size: 72px; font-weight: bold; color: #8b3a0f; line-height: 1; }
        .error-title { font-size: 22px; margin: 12px 0 8px; }
        .error-msg   { color: #7a6a5a; line-height: 1.6; margin-bottom: 28px; }
        .btn         { display: inline-block; background: #8b3a0f; color: #fff;
                       padding: 10px 24px; border-radius: 3px; text-decoration: none; font-size: 15px; }
        .btn:hover   { background: #6b2c08; }
    </style>
</head>
<body>
    <div class="error-card">
        <div class="error-code">403</div>
        <h1 class="error-title">Access Forbidden</h1>
        <p class="error-msg">You do not have permission to access this page.<br>
            If you believe this is an error, please contact support.</p>
        <a href="/dashboard" class="btn">Return to Dashboard</a>
    </div>
</body>
</html>
