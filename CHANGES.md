# Registration integrity fixes — 2 September 2026

> **Hotfix, 3 September 2026: deleting a user returned a 500.**
>
> Reported error:
>
>     SQLSTATE[23000]: Integrity constraint violation: 1451 Cannot delete or
>     update a parent row: a foreign key constraint fails (`santapardb`.`games`,
>     CONSTRAINT `fk_games_created_by` FOREIGN KEY (`created_by`)
>     REFERENCES `users` (`id`))
>
> This is a long-standing bug, not something the earlier changes introduced —
> `deleteUser()` ran a bare `DELETE FROM users` and its comment claimed
> "cascade rules in the schema handle related records". Three of the ten
> foreign keys pointing at `users` have no `ON DELETE` rule at all, so MySQL
> refused the delete and the raw PDO error reached the browser.
>
> Deletion now resolves those references itself, inside a transaction, before
> removing the row. See *Deleting a user* below.

> **Hotfix, 2 September 2026 (later the same day): sign-in returned a 500.**
>
> Cause: `AuthController::login()` calls `countRecentLoginAttempts()` as its
> very first action, and that query filtered on `login_attempts`.`action` — a
> column added by migration `002`. With the new code deployed but the migration
> not yet applied, MySQL returned *Unknown column 'action' in 'where clause'*
> and every login attempt failed before it reached the password check.
>
> Fixed in `UserModel`: the presence of the column is now detected once per
> request and the queries fall back to the pre-migration behaviour when it is
> absent, so signing in never depends on a migration having been run. A warning
> is written to the error log while the column is missing, and registration
> rate limiting stays inactive until you apply `002`.
>
> Reproduced against a real MySQL server on the pre-migration schema, and
> verified fixed on both the migrated and unmigrated schema (see *Verification*
> at the end).
>
> Also added `cron/diagnose.php` — a read-only check that reports PHP version,
> extensions, config constants, which migrations are applied, account counts,
> and the last errors. Run it first whenever something looks wrong:
>
>     php /path/to/cron/diagnose.php

Every change below addresses one of the causes of invalid, unverifiable or
duplicate user rows appearing in the `users` table.

---

## 1. Account creation is now atomic

**Was:** `AuthController::register()` inserted the user row, then separately
inserted the verification token, then sent the email, then wrote the audit
entry — with no transaction. `logs/sp_errors.log` shows this failing for real
(`PDOException: MySQL server has gone away` at AuthController.php:181). Any
failure after the first insert left an account that could never be verified but
permanently held its username and email address.

**Now:**
- `UserModel::createWithVerificationToken()` writes the user row and the
  verification token inside a single transaction — both rows land or neither
  does.
- If the verification email cannot be sent, `UserModel::deleteUnverified()`
  removes the just-created account and the user is shown an actionable error
  instead of a "check your email" page for a mail that never went out.
- The audit write can no longer break a successful signup: it goes through
  `AuthController::safeAudit()`, which logs failures to `logs/sp_errors.log`.

## 2. Duplicate usernames and emails no longer 500

**Was:** uniqueness was checked with a `SELECT`, then inserted milliseconds
later — two concurrent submissions both passed the check, and the second one
raised an uncaught duplicate-key `PDOException` (HTTP 500).

**Now:** `UserModel::create()` catches SQLSTATE 23000 / errno 1062 and converts
it to `App\Models\DuplicateUserException`, which identifies whether the clash
was on `uq_users_username` or `uq_users_email`. The controller turns that into
"That username is already taken." Non-duplicate database errors are re-thrown
untouched.

## 3. The registration rate limit actually works

**Was:** the limit counted rows in `login_attempts`, but registration never
wrote to that table — only failed logins did. `RATE_REGISTER_MAX` could never
be reached, so a script could create accounts without limit.

**Now:**
- `login_attempts` has an `action` column (`login` / `register`).
- `UserModel::recordRegistrationAttempt()` and
  `countRecentRegistrationAttempts()` record and read registration events.
- Login counting filters on `action = 'login'`, so the two limits stay separate.
- An attempt is recorded when the CAPTCHA fails and when a row is about to be
  created — a genuine user correcting a typo is not locked out for it.

## 4. CAPTCHA fails closed

**Was:** `BaseController::verifyCaptcha()` returned `true` when the secret key
was empty, and returned `true` again if Cloudflare could not be reached. A
blank config value or a network blip silently disabled bot protection.

**Now:**
- An empty secret returns `false` in production (still skipped outside
  production for local development).
- An unreachable siteverify endpoint returns `false`, after one retry with a
  300 ms backoff, using cURL with a 5 s connect / 10 s total timeout and a
  stream fallback.
- The `hostname` in Cloudflare's response is validated against `APP_URL`, so a
  token minted on another site is rejected.
- Cloudflare's `error-codes` are logged, and an `idempotency_key` is sent.

## 5. Email validation

**Was:** `filter_var($email, FILTER_VALIDATE_EMAIL)` only — which accepts
`x@example` and `bob@localhost`, neither of which can receive mail.

**Now:** `App\Helpers\EmailValidator` rejects domains with no TLD, IP-literal
domains, control characters and header-injection attempts, addresses over 254
characters, and known disposable providers (extendable via
`app/config/disposable_domains.txt`). With `REGISTER_CHECK_EMAIL_DNS=true` it
also confirms the domain has an MX/A/AAAA record before an account is created.
`canonicalize()` folds provider aliases (Gmail dots and `+tags`) so one mailbox
cannot quietly register many accounts.

## 6. Date of birth

**Was:** `createFromFormat('Y-m-d', ...)` without the `!` prefix and without
checking `getLastErrors()`. `2011-02-31` was silently accepted as 3 March 2011,
year `0001` was accepted, and because the unspecified time fields defaulted to
"now", the exact 13th-birthday boundary depended on the hour of submission.

**Now:** `AuthController::validateDateOfBirth()` parses strictly with `!Y-m-d`,
checks `getLastErrors()`, rejects dates before `MIN_BIRTH_YEAR` (1900), rejects
future dates, and enforces `MIN_REGISTRATION_AGE` (13) on a stable date
boundary.

## 7. Field length and character handling

- `mb_strlen()` replaces `strlen()`, so a three-byte character is one character
  and non-Latin names are measured correctly.
- Input is rejected outright if it is not valid UTF-8 (`mb_check_encoding`).
- The real-name pattern accepts Unicode letters, marks, spaces, apostrophes,
  hyphens and periods (`J. R. Smith` previously failed) and requires at least
  two letters.
- Passwords are capped at 72 bytes, the point at which bcrypt silently truncates.

## 8. Unverified accounts are cleaned up

**Was:** nothing ever deleted them. `cron/session_cleanup.php` only pruned
sessions and login attempts, so abandoned and bot signups accumulated forever
and blocked the real owner of that username or address from registering.

**Now:** `cron/purge_unverified_users.php` deletes accounts still unverified
after `UNVERIFIED_ACCOUNT_TTL_DAYS` (7), logging each one. It supports
`--dry-run`, takes a lock file so overlapping runs cannot collide, prunes stale
rate-limit rows, and rotates any log in `logs/` over 8 MB into three compressed
archives (`logs/email.log` had reached 40 MB).

Schedule it daily:

    20 3 * * * php /path/to/cron/purge_unverified_users.php >> /path/to/logs/cleanup.log 2>&1

## 9. Schema matched to the application

`database/migrations/002_registration_integrity.sql` (and `001` for fresh
installs):

- `users.is_active` now defaults to **0**, not 1. The old default meant any row
  created by hand, a seed or a restore was immediately loginable.
- `login_attempts.action` column plus index `(ip_address, action, attempted_at)`.
- Index `idx_users_unverified (is_active, email_verified_at, created_at)` to
  support the purge.
- A commented-out `DELETE` for the accounts already stranded by the old code —
  review the `SELECT` above it, then uncomment.

The migration is guarded by `information_schema` checks and is safe to re-run.

## 10. Housekeeping and hardening

- Removed eight empty `.well-known/logs233/index.php` files, one in every
  directory including `vendor/`. Nothing in this codebase creates them; that
  layout is characteristic of a web-shell staging attempt. **Please review
  hosting access logs for requests to those paths and check FTP/cPanel access.**
- Removed stale copies that shipped in the tree: `app/config/app-old1.php`,
  `app/Services/EmailService-old1.php`, `public/.htaccess-old1`, and a stray
  `vendor/phpmailer/phpmailer/src/AI PHPMailer/` directory. Copies were kept
  outside the deployable tree rather than discarded.
- The root `.htaccess` previously kept every deny rule inside
  `<IfModule mod_rewrite.c>`. If that module were ever disabled the entire
  source tree, including `.env`, became browsable. Denials for dotfiles,
  backups, logs, dumps and private directories are now unconditional, directory
  listings are off, and `logs/`, `uploads/`, `app/`, `database/` and `cron/`
  each carry their own deny-all `.htaccess` that also disables PHP execution.

---

---

## 11. Deleting a user

**Was:** `UserModel::deleteUser()` issued `DELETE FROM users WHERE id = :id` and
relied on the schema to tidy up. Of the ten foreign keys referencing `users`,
seven cascade and one sets null, but three do not:

| Column | Nullable | What it means |
|---|---|---|
| `games.created_by` | no | Every game must have an owner |
| `game_players.user_id` | yes | A seat in a game |
| `game_settings.updated_by` | yes | Who last changed a setting |

Any account that had ever created a game therefore could not be deleted, and
the failure surfaced as an unhandled `PDOException` — a 500 page, with no
indication of what was wrong.

**Now:** `deleteUser()` runs everything in a single transaction:

1. Seats in games that are still running (`pending`, `active`, `stuck`) are
   handed to the computer player, so the game continues instead of stalling on
   a player who no longer exists.
2. Seats in finished games are detached from the account but kept. Because
   `game_players` stores `player_name` on the row, past results and standings
   still read correctly.
3. Games the account created are transferred to the admin performing the
   deletion. If no destination account is given, the deletion is refused with
   an explanation rather than a partial change.
4. Any other non-cascading reference is discovered by reading the live foreign
   keys from `information_schema`, so a table added to the database later
   cannot reintroduce this error. Nullable columns are cleared; a `NOT NULL`
   one is reported by table name.
5. The user row is deleted; the remaining constraints cascade as designed.

Because it is one transaction, a refused deletion leaves the database exactly
as it was — no half-detached seats.

**In the admin UI:** the Danger Zone on the user edit screen now states how
many games will transfer to you, the browser confirmation repeats it, and the
success message summarises what happened. If a deletion is still blocked, the
reason is shown as a normal error message and recorded in the audit log as
`admin_user_delete_blocked` instead of producing a 500.

**Also fixed:** `purgeUnverified()` now skips any account a game still refers
to. An unverified account should never own a game, but if one somehow did, a
single constraint violation would have aborted the whole nightly purge.
`deleteUnverified()` — used to roll back a registration when the verification
email fails — no longer lets a database error become the error the user sees.

**Migration `003_user_deletion.sql`** (optional but recommended) changes
`game_players.user_id` and `game_settings.updated_by` to `ON DELETE SET NULL`
so the schema agrees with the application. `games.created_by` is deliberately
left restrictive: it is `NOT NULL`, a game must always have an owner, and the
application should choose who inherits it rather than the database silently
discarding it. The migration ends by listing anything that still blocks a
deletion.

**The code fix does not depend on the migration** — it was verified passing on
the unmigrated schema too, so you can deploy the files now and apply `003`
whenever convenient.


## New configuration

Added to `app/config/app.php` and `.env`:

| Constant | Default | Purpose |
| --- | --- | --- |
| `MIN_REGISTRATION_AGE` | 13 | Minimum age to hold an account |
| `MIN_BIRTH_YEAR` | 1900 | Earliest plausible birth year |
| `REGISTER_CHECK_EMAIL_DNS` | true | Require an MX/A record for the email domain |
| `UNVERIFIED_ACCOUNT_TTL_DAYS` | 7 | Age at which unverified accounts are purged |

## Files added

- `app/Helpers/EmailValidator.php`
- `app/Models/DuplicateUserException.php`
- `app/Models/UserDeletionException.php`
- `cron/purge_unverified_users.php`
- `cron/diagnose.php`
- `database/migrations/002_registration_integrity.sql`
- `database/migrations/003_user_deletion.sql`
- `logs/.htaccess`, `uploads/.htaccess`, `app/.htaccess`, `database/.htaccess`, `cron/.htaccess`

## Files changed

- `app/Controllers/AdminController.php`
- `app/Controllers/AuthController.php`
- `app/Controllers/BaseController.php`
- `app/Views/admin/user_edit.php`
- `app/Models/UserModel.php`
- `app/config/app.php`
- `database/migrations/001_initial_schema.sql`
- `.htaccess`, `.env`

## Verification performed

Checked with PHP 8.3.9 CLI against a real MySQL 9.7 server, with the schema
loaded from the **original** `001_initial_schema.sql` so the upgrade path
matches the live database:

- The reported login failure is reproduced on the unmigrated schema
  (*Unknown column 'action'*), and no longer occurs with the patched
  `UserModel` — verified on all three states: unmigrated, migrated, and a
  fresh install.
- `AuthController::login()` driven end to end against the real database on the
  unmigrated schema: correct password establishes a session and writes
  `login_success`; wrong password is rejected, records one failed attempt, and
  writes `login_failed`. No fatal error in either case.
- Migration `002` applied cleanly to the original schema and is genuinely
  idempotent — running it twice reports "already exists" and changes nothing.
  Afterwards `login_attempts.action`, `idx_la_ip_action_time`,
  `idx_users_unverified` are present and `users.is_active` defaults to 0.
- Against the live database: atomic create writes the user and verification
  token together, the new account is inactive, a duplicate username raises
  `DuplicateUserException`, rollback removes the user and cascades the token,
  and the purge deletes a 30-day-old unverified account while leaving a
  verified one untouched.
- `tests/rate_limit_schema_test.php` — 12 assertions covering both schema
  states, including that signup attempts never pollute the login limit when
  the column is missing.

Also checked:

- `php -l` clean across all 112 PHP files in `app/`, `cron/` and `public/`.
- `tests/validation_test.php` — 38 assertions covering email rejection and
  canonicalisation, strict date-of-birth parsing and the age boundary, password
  length in characters and bytes, and duplicate-key conversion. All pass.
- `tests/register_flow_test.php` — the registration flow with the database and
  mailer stubbed, across five scenarios:
  - *happy path*: one atomic create, mail sent, audit written, confirmation shown
  - *mail failure*: account created then rolled back, `register_failed_email`
    audited, error page shown, no orphan left behind
  - *duplicate key*: no user created, "That username is already taken."
  - *invalid input*: disposable address, one-character name and `2011-02-31`
    all rejected, no user created, no rate-limit strike
  - *rate limited*: blocked before any work, `register_rate_limited` audited
- Log rotation exercised against the real 39.7 MB `logs/email.log`: archived to
  2.5 MB, truncated in place, and idempotent on a second run.

### User deletion (3 September)

- The reported failure is reproduced first in the test itself: a raw
  `DELETE FROM users` on an account that created a game returns error 1451, on
  the same schema the site runs.
- `tests/user_delete_test.php` — 26 assertions against the real MySQL server,
  run on three schema states (pre-`002`, post-`002`, and a fresh install with
  all three migrations). All pass on each:
  - the account is deleted, its game is transferred to the admin, its seat in
    the running game becomes a computer player, and `player_name` survives
  - a seat in a finished game is detached but not computerised, and the row
    remains for history
  - with no destination account the deletion is refused, and the seat and game
    are found unchanged afterwards — the transaction rolled back cleanly
  - an account with no games deletes cleanly and its audit entries are kept
    with the user detached
  - `purgeUnverified()` completes without a constraint error, removing an
    unreferenced stale account while leaving a referenced one in place
- Migration `003` applied to all three databases and re-run on each: reports
  "already correct" and changes nothing the second time. Afterwards
  `game_players.user_id` and `game_settings.updated_by` read `SET NULL`, and
  the closing report lists only `games.created_by`, as intended.
- The full earlier suite re-run after these changes: 38 + 12 + 15 assertions
  and all five registration scenarios still pass, and `php -l` is clean across
  every PHP file.

