# Santa Paravia and Fiumaccio — Online Multiplayer Edition

> A faithful PHP/MySQL web adaptation of the classic 1978 medieval city-state management game by George Blank.  
> 1–6 players (human or AI), turn-based, with email notifications, MFA, and a full admin panel.

---

## Table of Contents

1. [Requirements](#requirements)
2. [Quick Start](#quick-start)
3. [Directory Structure](#directory-structure)
4. [Configuration](#configuration)
5. [Database Setup](#database-setup)
6. [Web Server Configuration](#web-server-configuration)
7. [Cron Jobs](#cron-jobs)
8. [Security Checklist](#security-checklist)
9. [Admin Panel](#admin-panel)
10. [Development Notes](#development-notes)
11. [Game Rules Reference](#game-rules-reference)
12. [Licence](#licence)

---

## Requirements

| Component | Minimum | Recommended |
|-----------|---------|-------------|
| PHP       | 8.2     | 8.3         |
| MySQL     | 8.0     | 8.0 latest  |
| Web server| Apache 2.4 + mod_rewrite | Nginx 1.24 |
| PHP extensions | pdo_mysql, openssl, mbstring, json, session | + intl |
| Composer (optional) | — | For PHPMailer / QR code library |

---

## Quick Start

```bash
# 1. Clone / upload the project
git clone https://github.com/yourname/santa-paravia.git /var/www/paravia
cd /var/www/paravia

# 2. Copy and configure environment
cp .env.example .env
nano .env          # fill in all CHANGE_ME values

# 3. Create the database
mysql -u root -p -e "CREATE DATABASE santa_paravia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p -e "CREATE USER 'paravia_user'@'localhost' IDENTIFIED BY 'strong_password';"
mysql -u root -p -e "GRANT ALL PRIVILEGES ON santa_paravia.* TO 'paravia_user'@'localhost'; FLUSH PRIVILEGES;"

# 4. Run migrations
mysql -u paravia_user -p santa_paravia < database/migrations/001_initial_schema.sql

# 5. Seed default settings
php database/seeds/GameSettingsSeeder.php

# 6. Set permissions
chmod 755 /var/www/paravia
chmod -R 755 /var/www/paravia/public
chmod 600 /var/www/paravia/.env
chown -R www-data:www-data /var/www/paravia

# 7. Configure your web server (see below)

# 8. Install cron jobs (see below)

# 9. Create the first admin user via MySQL
# (register normally, then promote via SQL — see Admin Panel section)
```

---

## Directory Structure

```
/var/www/paravia/
├── app/
│   ├── config/
│   │   ├── app.php             # Loads .env, defines all constants
│   │   └── database.php        # PDO singleton factory
│   ├── Controllers/
│   │   ├── BaseController.php
│   │   ├── AuthController.php
│   │   ├── GameController.php
│   │   ├── ProfileController.php
│   │   ├── AdminController.php
│   │   ├── FriendController.php
│   │   ├── InvitationController.php
│   │   └── ApiController.php
│   ├── Helpers/
│   │   ├── SessionHelper.php
│   │   └── ViewHelper.php
│   ├── Middleware/
│   │   ├── AuthMiddleware.php
│   │   ├── AdminMiddleware.php
│   │   └── CsrfMiddleware.php
│   ├── Models/
│   │   ├── BaseModel.php
│   │   ├── UserModel.php
│   │   ├── GameModel.php
│   │   ├── GamePlayerModel.php
│   │   ├── GameSettingsModel.php
│   │   ├── EmailQueueModel.php
│   │   ├── AuditLogModel.php
│   │   ├── FriendModel.php
│   │   └── InvitationModel.php
│   ├── Router.php
│   ├── Services/
│   │   ├── EmailService.php
│   │   ├── GameEngineService.php
│   │   └── MfaService.php
│   └── Views/
│       ├── admin/
│       ├── auth/
│       ├── emails/
│       ├── errors/
│       ├── game/
│       ├── layouts/
│       ├── partials/
│       └── profile/
├── cron/
│   ├── send_email.php
│   ├── turn_timeout.php
│   ├── daily_digest.php
│   ├── weekly_digest.php
│   ├── session_cleanup.php
│   └── audit_trim.php
├── database/
│   ├── migrations/001_initial_schema.sql
│   └── seeds/GameSettingsSeeder.php
├── public/                     # Web root — point your server here
│   ├── .htaccess
│   ├── index.php
│   ├── css/app.css
│   └── js/
│       ├── app.js
│       └── admin.js
├── .env                        # NOT committed — copy from .env.example
├── .env.example
└── README.md
```

---

## Configuration

All configuration is in `.env`. Key variables:

| Variable | Purpose |
|----------|---------|
| `APP_ENV` | `production` or `development`. In development, errors are displayed; in production they are logged only. |
| `APP_URL` | Full public URL, no trailing slash. Used in email links. |
| `APP_KEY` | 32-byte hex secret. Regenerate if compromised: `php -r "echo bin2hex(random_bytes(32));"` |
| `BCRYPT_COST` | Password hashing cost. Increase on faster hardware. |
| `DB_*` | MySQL connection details. |
| `SESSION_LIFETIME` | Idle session timeout in seconds (default 7200 = 2h). |
| `SESSION_ABSOLUTE` | Hard session expiry in seconds (default 86400 = 24h). |
| `MAIL_*` | SMTP credentials for outbound email. |
| `MFA_ENCRYPTION_KEY` | 32-byte hex key for AES-256 TOTP secret encryption. **Different from APP_KEY.** |
| `RATE_LOGIN_MAX` | Max failed logins before IP lockout (default 5). |

---

## Database Setup

### Initial migration

```bash
mysql -u paravia_user -p santa_paravia < database/migrations/001_initial_schema.sql
```

This creates all 13 tables:

`users`, `sessions`, `login_attempts`, `verification_tokens`, `mfa_backup_codes`,
`games`, `game_players`, `turn_history`, `friends`, `invitations`,
`game_settings`, `email_queue`, `audit_log`

### Seeder

```bash
php database/seeds/GameSettingsSeeder.php
```

Inserts the singleton `game_settings` row with defaults (run once after migration).

### Promoting a user to admin

After registering your first account through the web UI:

```sql
UPDATE users SET is_admin = 1 WHERE username = 'your_username';
```

---

## Web Server Configuration

### Apache (recommended — .htaccess included)

Point `DocumentRoot` to the `public/` directory:

```apache
<VirtualHost *:443>
    ServerName paravia.example.com
    DocumentRoot /var/www/paravia/public

    <Directory /var/www/paravia/public>
        AllowOverride All
        Require all granted
    </Directory>

    # Deny access to sensitive files outside public/
    <DirectoryMatch "/var/www/paravia/(app|cron|database|\.env)">
        Require all denied
    </DirectoryMatch>

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/paravia.example.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/paravia.example.com/privkey.pem

    ErrorLog  /var/log/apache2/paravia_error.log
    CustomLog /var/log/apache2/paravia_access.log combined
</VirtualHost>

# HTTP → HTTPS redirect
<VirtualHost *:80>
    ServerName paravia.example.com
    Redirect permanent / https://paravia.example.com/
</VirtualHost>
```

Ensure `mod_rewrite` and `mod_ssl` are enabled:

```bash
a2enmod rewrite ssl
systemctl reload apache2
```

### Nginx (alternative)

```nginx
server {
    listen 443 ssl http2;
    server_name paravia.example.com;
    root /var/www/paravia/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/paravia.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/paravia.example.com/privkey.pem;
    ssl_protocols       TLSv1.2 TLSv1.3;
    ssl_ciphers         HIGH:!aNULL:!MD5;

    # Deny access to sensitive directories
    location ~ ^/(app|cron|database|\.env) {
        deny all;
        return 404;
    }

    # Route all requests through index.php
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass   unix:/run/php/php8.3-fpm.sock;
        fastcgi_index  index.php;
        fastcgi_param  SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include        fastcgi_params;
    }

    # Static assets — long cache headers
    location ~* \.(css|js|ico|png|jpg|woff2?)$ {
        expires     1y;
        add_header  Cache-Control "public, immutable";
        access_log  off;
    }

    access_log /var/log/nginx/paravia_access.log;
    error_log  /var/log/nginx/paravia_error.log;
}

server {
    listen 80;
    server_name paravia.example.com;
    return 301 https://$host$request_uri;
}
```

---

## Cron Jobs

Add the following to the web server user's crontab (`crontab -u www-data -e`):

```cron
# Send queued emails — every 5 minutes
*/5 * * * * php /var/www/paravia/cron/send_email.php >> /var/log/paravia/email.log 2>&1

# Check turn timeouts — every 15 minutes
*/15 * * * * php /var/www/paravia/cron/turn_timeout.php >> /var/log/paravia/timeout.log 2>&1

# Daily digest emails — 08:00 UTC
0 8 * * * php /var/www/paravia/cron/daily_digest.php >> /var/log/paravia/digest.log 2>&1

# Weekly digest emails — Sundays 08:00 UTC
0 8 * * 0 php /var/www/paravia/cron/weekly_digest.php >> /var/log/paravia/digest.log 2>&1

# Session cleanup — hourly
0 * * * * php /var/www/paravia/cron/session_cleanup.php >> /var/log/paravia/cleanup.log 2>&1

# Audit log trim — Sundays 03:00 UTC
0 3 * * 0 php /var/www/paravia/cron/audit_trim.php >> /var/log/paravia/audit.log 2>&1
```

Create the log directory:

```bash
mkdir -p /var/log/paravia
chown www-data:www-data /var/log/paravia
```

---

## Security Checklist

Before going live, verify each item:

- [ ] `.env` is **not** inside `public/` and is not accessible via HTTP
- [ ] `APP_KEY` is a unique 32-byte random hex string
- [ ] `MFA_ENCRYPTION_KEY` is a **different** unique 32-byte random hex string
- [ ] `APP_ENV=production` (disables error display, enables error logging)
- [ ] HTTPS is enforced — HTTP redirects to HTTPS
- [ ] MySQL user has only `SELECT`, `INSERT`, `UPDATE`, `DELETE` on the app database (no `DROP`, `CREATE`)
- [ ] Database is **not** accessible from the public internet (bind to `127.0.0.1`)
- [ ] `php.ini`: `display_errors = Off`, `log_errors = On`, `error_log = /var/log/php_errors.log`
- [ ] File permissions: `public/` is `755`, `.env` is `600`, `cron/` is not web-accessible
- [ ] PHP sessions use a custom path outside `public/` — configured in `app/config/app.php`
- [ ] SMTP credentials use a dedicated sending account, not a personal inbox
- [ ] Regular database backups scheduled (outside this application)
- [ ] `BCRYPT_COST` tested with `time php -r "password_hash('test', PASSWORD_BCRYPT, ['cost'=>12]);"` — target ~100–300ms

---

## Admin Panel

Access the admin panel at `/admin` after promoting a user to admin (see Database Setup).

### Sections

| Path | Purpose |
|------|---------|
| `/admin` | Dashboard — user/game counts, recent registrations, alert banners for stuck games and failed emails |
| `/admin/users` | Search, activate/deactivate, promote to admin, force-verify email, delete users |
| `/admin/settings` | Adjust max active games, turn timeout days, minimum human players |
| `/admin/maintenance` | Repair or abandon stuck/inactive games, bulk-delete old completed games |
| `/admin/audit-log` | Searchable log of all significant actions with IP, user agent, and metadata |
| `/admin/email-queue` | View pending/sent/failed emails, retry failures, delete items |

---

## Development Notes

### Running locally

```bash
# PHP built-in server (development only)
cd /var/www/paravia
php -S localhost:8080 -t public/

# With a custom router (handles all routes)
php -S localhost:8080 public/index.php
```

Set `APP_ENV=development` in `.env` to enable:
- Full error display with stack traces
- Relaxed session cookie (no `Secure` flag over HTTP)

### Optional Composer packages

The application works without Composer. Installing these packages enables enhanced features:

```bash
composer require phpmailer/phpmailer      # Preferred SMTP delivery over mail()
composer require endroid/qr-code          # High-quality QR codes for MFA setup
```

After installing, the classes are auto-detected by the service classes.

### Adding email templates

Create template files in `app/Views/emails/`:

- `app/Views/emails/your_template.php` — HTML version
- `app/Views/emails/your_template_text.php` — Plain text version (optional; auto-generated if absent)

Available variables in every template: `$appName`, `$appUrl`, plus any variables passed to `EmailService::queue()`.

### Adding a new route

In `app/Router.php`, add to the `$routes` array:

```php
['GET',  '/my-path',        'MyController@myMethod'],
['POST', '/my-path',        'MyController@myPost'],
['GET',  '/my-path/{id}',   'MyController@show'],
```

The router auto-applies middleware:
- All `/admin/*` routes → `AdminMiddleware` (requires `is_admin = 1`)
- All routes except auth + public → `AuthMiddleware` (requires login)
- All `POST`/`PUT`/`PATCH`/`DELETE` routes → `CsrfMiddleware`

---

## Game Rules Reference

The game engine (`app/Services/GameEngineService.php`) implements the original R004–R035 rules:

| Rule | Description |
|------|-------------|
| R004 | Starting resources: 1000 florins, 5 ha land, 100 serfs, 20 soldiers, 50 grain |
| R009 | Weather roll (0–8) determines harvest quality and grain/land prices |
| R010–R015 | Year-end: rats, harvest yield, tax collection, plague (5%), starvation, serf births/migration |
| R016 | Tax revenue estimate: customs × merchants + sales × (serfs+merchants) + income × nobles + fines |
| R017 | Title progression: Sir/Lady → Baron/Baroness → Earl/Countess → Duke/Duchess → Prince/Princess → King/Queen |
| R020–R024 | Player decisions: land buy/sell, tax rates (0–100% customs/sales, 0–25% income), public works, grain release %, platoon purchase |
| R026 | Bankruptcy: treasury < −(10,000 × title_level) |
| R027 | Invasion: triggered when soldiers < serfs/3 and treasury < 0; strongest neighbour attacks |
| R028–R035 | Computer AI decision tree: maintains soldier ratio, buys land aggressively, sets moderate taxes |

**Win condition:** Achieve level 6 title (King/Queen) while maintaining sufficient army and treasury.

**Death by age:** Each year there is a chance of natural death based on the game start year + player title. Higher titles survive longer.

---

## Licence

This web adaptation is a fan project.  
The original **Santa Paravia and Fiumaccio** game is © 1978, 2000 **George Blank**.  
The original BASIC source code was released into the public domain by the author.

This codebase is licensed under the GNU General Public License v3.0.
See `LICENSE` for full terms.
