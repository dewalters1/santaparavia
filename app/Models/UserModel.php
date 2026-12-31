<?php

/**
 * app/Models/UserModel.php
 *
 * All database operations that concern the `users` table.
 * Also manages email_verification tokens and mfa_backup_codes.
 */

declare(strict_types=1);

namespace App\Models;

class UserModel extends BaseModel
{
    // ── Lookups ───────────────────────────────────────────────────────────────

    /**
     * Find a user by primary key.
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM `users` WHERE `id` = :id LIMIT 1",
            [':id' => $id]
        );
    }

    /**
     * Find a user by username (case-insensitive).
     *
     * @return array<string,mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM `users` WHERE LOWER(`username`) = LOWER(:username) LIMIT 1",
            [':username' => $username]
        );
    }

    /**
     * Find a user by primary email address.
     *
     * @return array<string,mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM `users` WHERE LOWER(`email`) = LOWER(:email) LIMIT 1",
            [':email' => $email]
        );
    }

    /**
     * Find a user by username OR email (for login).
     *
     * @return array<string,mixed>|null
     */
    public function findByUsernameOrEmail(string $identifier): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM `users`
             WHERE LOWER(`username`) = LOWER(:id1)
                OR LOWER(`email`)    = LOWER(:id2)
             LIMIT 1",
            [':id1' => $identifier, ':id2' => $identifier]
        );
    }

    // ── Registration ──────────────────────────────────────────────────────────

    /**
     * Create a new user record (unverified, inactive).
     *
     * @param  array<string,mixed> $data  Keys: username, email, password_hash,
     *                                         real_name, date_of_birth
     * @return int  New user ID
     * @throws DuplicateUserException  If the username or email is already taken
     */
    public function create(array $data): int
    {
        try {
            return $this->insert('users', [
                'username'      => $data['username'],
                'email'         => $data['email'],
                'password_hash' => $data['password_hash'],
                'real_name'     => $data['real_name'],
                'date_of_birth' => $data['date_of_birth'],
                'is_active'     => 0,               // inactive until email verified
                'is_admin'      => 0,
            ]);
        } catch (\PDOException $e) {
            // Unique-key violation: the SELECT-then-INSERT check lost a race with
            // a concurrent (or double-submitted) registration.
            throw DuplicateUserException::fromPdoException($e);
        }
    }

    /**
     * Atomically create a user together with their registration verification
     * token. Either both rows exist afterwards, or neither does.
     *
     * Closes the window in which a failure between the two inserts left an
     * account that could never be verified but still occupied its username and
     * email address.
     *
     * @param  array<string,mixed> $data           Same keys as create()
     * @param  string              $token          Registration verification token
     * @param  int                 $expirySeconds  Token lifetime
     * @return int  New user ID
     * @throws DuplicateUserException  If the username or email is already taken
     */
    public function createWithVerificationToken(
        array  $data,
        string $token,
        int    $expirySeconds = 86400
    ): int {
        return $this->transaction(function () use ($data, $token, $expirySeconds): int {
            $userId = $this->create($data);
            $this->createVerificationToken($userId, $token, 'register', $expirySeconds);
            return $userId;
        });
    }

    /**
     * Delete a user that has never completed email verification.
     *
     * Used to undo a registration whose verification email could not be sent, so
     * the address and username are released instead of being squatted forever.
     * Refuses to touch verified or active accounts.
     *
     * @return bool  True if a row was removed
     */
    public function deleteUnverified(int $userId): bool
    {
        try {
            return $this->execute(
                "DELETE FROM `users`
                  WHERE `id` = :id
                    AND `is_active` = 0
                    AND `email_verified_at` IS NULL",
                [':id' => $userId]
            )->rowCount() > 0;
        } catch (\PDOException $e) {
            // A brand-new account has nothing referring to it, but never let
            // the rollback path itself become the error the user sees.
            error_log('[UserModel] could not remove unverified account #' . $userId . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Purge accounts that were never verified within the grace period.
     * Related email_verification rows are removed by ON DELETE CASCADE.
     *
     * @param  int $olderThanDays  Grace period before an unverified account is dropped
     * @return int Number of accounts removed
     */
    public function purgeUnverified(int $olderThanDays = 7): int
    {
        // Skip anything a game still points at. An unverified account should
        // never own or occupy a game, but if one somehow does, a foreign-key
        // violation here would abort the whole nightly run.
        return $this->execute(
            "DELETE FROM `users`
              WHERE `is_active` = 0
                AND `email_verified_at` IS NULL
                AND `created_at` < DATE_SUB(NOW(), INTERVAL :days DAY)
                AND `id` NOT IN (SELECT `created_by` FROM `games`)
                AND `id` NOT IN (
                        SELECT `user_id` FROM `game_players` WHERE `user_id` IS NOT NULL
                    )",
            [':days' => $olderThanDays]
        )->rowCount();
    }

    /**
     * Return every stored email address on a given domain, lower-cased.
     * Used to detect addresses that differ only by aliasing (dots / +tags).
     *
     * @return string[]
     */
    public function getEmailsForDomain(string $domain): array
    {
        $rows = $this->fetchAll(
            "SELECT LOWER(`email`) AS email
               FROM `users`
              WHERE LOWER(`email`) LIKE :domain",
            [':domain' => '%@' . strtolower($domain)]
        );

        return array_column($rows, 'email');
    }

    // ── Email verification ────────────────────────────────────────────────────

    /**
     * Store an email verification token (type: register | password_reset | email_change).
     */
    public function createVerificationToken(int $userId, string $token, string $type, int $expirySeconds = 86400): void
    {
        // Invalidate any existing unused token of the same type
        $this->execute(
            "UPDATE `email_verification`
             SET `used_at` = NOW()
             WHERE `user_id` = :uid AND `type` = :type AND `used_at` IS NULL",
            [':uid' => $userId, ':type' => $type]
        );

        $this->insert('email_verification', [
            'user_id'    => $userId,
            'token'      => $token,
            'type'       => $type,
            'expires_at' => date('Y-m-d H:i:s', time() + $expirySeconds),
        ]);
    }

    /**
     * Find a valid (unused, unexpired) verification token.
     *
     * @return array<string,mixed>|null
     */
    public function findVerificationToken(string $token, string $type): ?array
    {
        return $this->fetchOne(
            "SELECT ev.*, u.id AS user_id
             FROM `email_verification` ev
             JOIN `users` u ON u.id = ev.user_id
             WHERE ev.`token`      = :token
               AND ev.`type`       = :type
               AND ev.`used_at`    IS NULL
               AND ev.`expires_at` > NOW()
             LIMIT 1",
            [':token' => $token, ':type' => $type]
        );
    }

    /**
     * Mark a verification token as consumed.
     */
    public function consumeVerificationToken(string $token): void
    {
        $this->execute(
            "UPDATE `email_verification` SET `used_at` = NOW() WHERE `token` = :token",
            [':token' => $token]
        );
    }

    /**
     * Invalidate all unused verification tokens of a given type for a user.
     * Used when resending a verification email so old links stop working.
     */
    public function deleteVerificationTokensByUser(int $userId, string $type): void
    {
        $this->execute(
            "UPDATE `email_verification`
                SET `used_at` = NOW()
              WHERE `user_id` = :user_id
                AND `type`    = :type
                AND `used_at` IS NULL",
            [':user_id' => $userId, ':type' => $type]
        );
    }

    /**
     * Activate the user account after email verification.
     */
    public function verifyEmail(int $userId): void
    {
        $this->update(
            'users',
            ['email_verified_at' => date('Y-m-d H:i:s'), 'is_active' => 1],
            '`id` = :id',
            [':id' => $userId]
        );
    }

    // ── Authentication ────────────────────────────────────────────────────────

    /**
     * Update last_login_at timestamp.
     */
    public function recordLogin(int $userId): void
    {
        $this->update(
            'users',
            ['last_login_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $userId]
        );
    }

    /**
     * Update the user's password hash.
     */
    public function updatePassword(int $userId, string $hash): void
    {
        $this->update(
            'users',
            ['password_hash' => $hash],
            '`id` = :id',
            [':id' => $userId]
        );
    }

    // ── Rate limiting (login attempts) ────────────────────────────────────────

    /**
     * Record a rate-limited attempt for an IP address.
     *
     * @param string $action  'login' (failed sign-in) or 'register' (signup submission)
     */
    public function recordLoginAttempt(string $ip, string $action = 'login'): void
    {
        $row = ['ip_address' => $ip];

        if ($this->loginAttemptsHasAction()) {
            $row['action'] = $action;
        } elseif ($action !== 'login') {
            // Without the column there is nowhere to store the distinction, and
            // writing registration rows would pollute the login limit. Skip.
            return;
        }

        $this->insert('login_attempts', $row);
    }

    /**
     * Does login_attempts have the `action` column from migration 002?
     *
     * Signing in must not depend on a migration having been applied: if the
     * column is missing the queries below fall back to the pre-migration
     * behaviour instead of throwing "Unknown column" and returning a 500.
     * The answer is looked up once per request.
     */
    private function loginAttemptsHasAction(): bool
    {
        static $hasColumn = null;

        if ($hasColumn !== null) {
            return $hasColumn;
        }

        try {
            $hasColumn = ((int) $this->fetchScalar(
                "SELECT COUNT(*) FROM `information_schema`.`COLUMNS`
                  WHERE `TABLE_SCHEMA` = DATABASE()
                    AND `TABLE_NAME`   = 'login_attempts'
                    AND `COLUMN_NAME`  = 'action'"
            )) > 0;
        } catch (\Throwable $e) {
            $hasColumn = false;
        }

        if (!$hasColumn) {
            error_log(
                '[UserModel] login_attempts.action is missing — registration rate '
                . 'limiting is inactive. Apply database/migrations/002_registration_integrity.sql.'
            );
        }

        return $hasColumn;
    }

    /**
     * Record a registration submission so the signup rate limit can see it.
     * Previously registrations were counted against the login_attempts table
     * but never written to it, which made the limit unreachable.
     */
    public function recordRegistrationAttempt(string $ip): void
    {
        $this->recordLoginAttempt($ip, 'register');
    }

    /**
     * Count registration submissions from an IP inside the given window.
     */
    public function countRecentRegistrationAttempts(string $ip, int $windowSeconds): int
    {
        return $this->countRecentLoginAttempts($ip, $windowSeconds, 'register');
    }

    /**
     * Count failed login attempts from an IP within the window.
     */
    public function countRecentLoginAttempts(string $ip, int $windowSeconds, string $action = 'login'): int
    {
        if (!$this->loginAttemptsHasAction()) {
            // Pre-migration schema: every row is a failed login. Registration
            // counts therefore have nothing to read and return 0, exactly as
            // they did before — rather than breaking the sign-in page.
            if ($action !== 'login') {
                return 0;
            }

            return (int) $this->fetchScalar(
                "SELECT COUNT(*) FROM `login_attempts`
                 WHERE `ip_address`   = :ip
                   AND `attempted_at` > DATE_SUB(NOW(), INTERVAL :window SECOND)",
                [':ip' => $ip, ':window' => $windowSeconds]
            );
        }

        return (int) $this->fetchScalar(
            "SELECT COUNT(*) FROM `login_attempts`
             WHERE `ip_address`   = :ip
               AND `action`       = :action
               AND `attempted_at` > DATE_SUB(NOW(), INTERVAL :window SECOND)",
            [':ip' => $ip, ':action' => $action, ':window' => $windowSeconds]
        );
    }

    /**
     * Remove stale login attempt records (housekeeping).
     */
    public function pruneLoginAttempts(int $olderThanSeconds = 3600): void
    {
        $this->execute(
            "DELETE FROM `login_attempts`
             WHERE `attempted_at` < DATE_SUB(NOW(), INTERVAL :age SECOND)",
            [':age' => $olderThanSeconds]
        );
    }

    // ── Profile update ────────────────────────────────────────────────────────

    /**
     * Update editable profile fields.
     *
     * @param array<string,mixed> $fields
     */
    public function updateProfile(int $userId, array $fields): void
    {
        $allowed = [
            'email_secondary',
            'email_notify_freq',
            'auto_add_to_games',
        ];

        $data = array_intersect_key($fields, array_flip($allowed));

        if (!empty($data)) {
            $this->update('users', $data, '`id` = :id', [':id' => $userId]);
        }
    }

    // ── Vacation mode ─────────────────────────────────────────────────────────

    /**
     * Enable vacation mode for a user.
     */
    public function enableVacation(int $userId): void
    {
        $this->update(
            'users',
            ['on_vacation' => 1, 'vacation_since' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $userId]
        );
    }

    /**
     * Disable vacation mode for a user.
     */
    public function disableVacation(int $userId): void
    {
        $this->update(
            'users',
            ['on_vacation' => 0, 'vacation_since' => null],
            '`id` = :id',
            [':id' => $userId]
        );
    }

    // ── MFA ───────────────────────────────────────────────────────────────────

    /**
     * Save an encrypted MFA secret and enable MFA.
     */
    public function enableMfa(int $userId, string $encryptedSecret): void
    {
        $this->update(
            'users',
            ['mfa_enabled' => 1, 'mfa_secret' => $encryptedSecret],
            '`id` = :id',
            [':id' => $userId]
        );
    }

    /**
     * Disable MFA and clear the secret.
     */
    public function disableMfa(int $userId): void
    {
        $this->update(
            'users',
            ['mfa_enabled' => 0, 'mfa_secret' => null],
            '`id` = :id',
            [':id' => $userId]
        );
        // Remove all backup codes
        $this->delete('mfa_backup_codes', '`user_id` = :uid', [':uid' => $userId]);
    }

    /**
     * Store hashed MFA backup codes, replacing any existing ones.
     *
     * @param string[] $hashedCodes
     */
    public function saveBackupCodes(int $userId, array $hashedCodes): void
    {
        $this->delete('mfa_backup_codes', '`user_id` = :uid', [':uid' => $userId]);

        foreach ($hashedCodes as $hash) {
            $this->insert('mfa_backup_codes', [
                'user_id'   => $userId,
                'code_hash' => $hash,
            ]);
        }
    }

    /**
     * Find an unused backup code that matches the given plaintext code.
     * Returns the row on match, null otherwise.
     *
     * @return array<string,mixed>|null
     */
    public function findBackupCode(int $userId, string $plainCode): ?array
    {
        $rows = $this->fetchAll(
            "SELECT * FROM `mfa_backup_codes`
             WHERE `user_id` = :uid AND `used_at` IS NULL",
            [':uid' => $userId]
        );

        foreach ($rows as $row) {
            if (password_verify($plainCode, $row['code_hash'])) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Mark a backup code as used.
     */
    public function consumeBackupCode(int $codeId): void
    {
        $this->update(
            'mfa_backup_codes',
            ['used_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $codeId]
        );
    }

    // ── Auto-add pool ─────────────────────────────────────────────────────────

    /**
     * Return users eligible for automatic game assignment.
     * Excludes users already in $excludeIds or at their active game limit.
     *
     * @param  int[]               $excludeIds
     * @param  int                 $maxActiveGames
     * @param  int                 $limit
     * @return array<int,array<string,mixed>>
     */
    public function getAutoAddPool(array $excludeIds, int $maxActiveGames, int $limit): array
    {
        $excludePlaceholders = $excludeIds
            ? implode(',', array_fill(0, count($excludeIds), '?'))
            : '0';

        $sql = "
            SELECT u.*
            FROM `users` u
            WHERE u.`is_active`        = 1
              AND u.`email_verified_at` IS NOT NULL
              AND u.`on_vacation`       = 0
              AND u.`auto_add_to_games` = 1
              AND u.`id` NOT IN ({$excludePlaceholders})
              AND (
                  SELECT COUNT(*)
                  FROM `game_players` gp
                  JOIN `games` g ON g.id = gp.game_id
                  WHERE gp.`user_id` = u.`id`
                    AND g.`status`   IN ('pending','active')
              ) < :max_games
            ORDER BY RAND()
            LIMIT {$limit}
        ";

        $bindings = array_merge($excludeIds, [
            ':max_games' => $maxActiveGames,
        ]);

        return $this->fetchAll($sql, $bindings);
    }

    // ── Admin operations ──────────────────────────────────────────────────────

    /**
     * Search users by username, email, or real_name (admin user management).
     *
     * @return array<int,array<string,mixed>>
     */
    public function searchUsers(string $query, int $limit = 50, int $offset = 0): array
    {
        $like = '%' . $query . '%';
        return $this->fetchAll(
            "SELECT `id`, `username`, `email`, `real_name`, `is_active`,
                    `is_admin`, `on_vacation`, `email_verified_at`, `last_login_at`, `created_at`
             FROM `users`
             WHERE `username`  LIKE :q1
                OR `email`     LIKE :q2
                OR `real_name` LIKE :q3
             ORDER BY `username`
             LIMIT {$limit} OFFSET {$offset}",
            [':q1' => $like, ':q2' => $like, ':q3' => $like]
        );
    }

    /**
     * Count total users (for pagination).
     */
    public function countAll(): int
    {
        return $this->count('users');
    }

    /**
     * Admin-level full update of a user record.
     *
     * @param array<string,mixed> $fields
     */
    public function adminUpdate(int $userId, array $fields): void
    {
        $allowed = [
            'username', 'email', 'real_name', 'date_of_birth',
            'is_active', 'is_admin', 'email_verified_at',
        ];

        $data = array_intersect_key($fields, array_flip($allowed));

        if (!empty($data)) {
            $this->update('users', $data, '`id` = :id', [':id' => $userId]);
        }
    }

    /**
     * Hard-delete a user account.
     *
     * Not every reference to `users` cascades. Three constraints are
     * RESTRICT/NO ACTION and previously caused a raw SQLSTATE 23000 (error
     * 1451) to reach the browser as a 500:
     *
     *   games.created_by         NOT NULL  — must be transferred to someone
     *   game_players.user_id     NULL ok   — seat is detached from the account
     *   game_settings.updated_by NULL ok   — attribution is cleared
     *
     * Everything is resolved inside one transaction before the row is removed,
     * so a deletion either completes fully or changes nothing.
     *
     * Game history is preserved: `game_players` keeps `player_name`, so past
     * results and leaderboards still read correctly. A seat in a game that is
     * still running is handed to the computer player so the game can continue
     * instead of stalling on a player who no longer exists.
     *
     * @param  int      $userId      Account to delete.
     * @param  int|null $reassignTo  User who inherits any games this account
     *                               created — normally the acting admin.
     * @return array<string,int|string[]> Summary of what was changed.
     *
     * @throws UserDeletionException When something still references the account
     *                               and cannot be resolved automatically.
     */
    public function deleteUser(int $userId, ?int $reassignTo = null): array
    {
        return $this->transaction(function () use ($userId, $reassignTo): array {
            $summary = [
                'seats_given_to_computer' => 0,
                'seats_detached'          => 0,
                'games_reassigned'        => 0,
                'references_cleared'      => [],
            ];

            // 1. Seats in games that are still running: hand over to the AI so
            //    the game does not stall on a player who no longer exists.
            $summary['seats_given_to_computer'] = $this->execute(
                "UPDATE `game_players` `gp`
                   JOIN `games` `g` ON `g`.`id` = `gp`.`game_id`
                    SET `gp`.`user_id` = NULL, `gp`.`is_computer` = 1
                  WHERE `gp`.`user_id` = :id
                    AND `g`.`status` IN ('pending', 'active', 'stuck')",
                [':id' => $userId]
            )->rowCount();

            // 2. Seats in finished games: detach only, so results stay readable.
            $summary['seats_detached'] = $this->execute(
                "UPDATE `game_players` SET `user_id` = NULL WHERE `user_id` = :id",
                [':id' => $userId]
            )->rowCount();

            // 3. Games this account created must belong to someone.
            $ownedGames = (int) $this->fetchScalar(
                "SELECT COUNT(*) FROM `games` WHERE `created_by` = :id",
                [':id' => $userId]
            );

            if ($ownedGames > 0) {
                if ($reassignTo === null || $reassignTo === $userId) {
                    throw new UserDeletionException(sprintf(
                        'This account created %d game%s. Choose another account to '
                        . 'take ownership of %s before deleting it.',
                        $ownedGames,
                        $ownedGames === 1 ? '' : 's',
                        $ownedGames === 1 ? 'it' : 'them'
                    ));
                }

                $summary['games_reassigned'] = $this->execute(
                    "UPDATE `games` SET `created_by` = :new WHERE `created_by` = :id",
                    [':new' => $reassignTo, ':id' => $userId]
                )->rowCount();
            }

            // 4. Any other non-cascading reference — including tables added to
            //    this database later. Nullable columns are cleared; a NOT NULL
            //    one is reported by name instead of surfacing a raw SQL error.
            foreach ($this->restrictingReferencesToUsers() as $ref) {
                if ($ref['table'] === 'games' && $ref['column'] === 'created_by') {
                    continue;   // handled above
                }

                $rows = (int) $this->fetchScalar(
                    "SELECT COUNT(*) FROM `{$ref['table']}` WHERE `{$ref['column']}` = :id",
                    [':id' => $userId]
                );

                if ($rows === 0) {
                    continue;
                }

                if (!$ref['nullable']) {
                    throw new UserDeletionException(sprintf(
                        'This account still has %d record%s in "%s" that cannot be '
                        . 'detached automatically. Remove or reassign them first.',
                        $rows,
                        $rows === 1 ? '' : 's',
                        $ref['table']
                    ));
                }

                $this->execute(
                    "UPDATE `{$ref['table']}` SET `{$ref['column']}` = NULL WHERE `{$ref['column']}` = :id",
                    [':id' => $userId]
                );
                $summary['references_cleared'][] = "{$ref['table']}.{$ref['column']} ({$rows})";
            }

            // 5. Remaining references cascade or are set to NULL by the schema.
            $this->delete('users', '`id` = :id', [':id' => $userId]);

            return $summary;
        });
    }

    /**
     * Foreign keys pointing at `users` that do NOT cascade or self-null.
     *
     * Read from the live schema rather than hard-coded, so a table added to the
     * database later cannot reintroduce the same 1451 error.
     *
     * @return array<int,array{table:string,column:string,nullable:bool}>
     */
    private function restrictingReferencesToUsers(): array
    {
        static $refs = null;

        if ($refs !== null) {
            return $refs;
        }

        try {
            $rows = $this->fetchAll(
                "SELECT k.`TABLE_NAME` AS `t`, k.`COLUMN_NAME` AS `c`, col.`IS_NULLABLE` AS `n`
                   FROM `information_schema`.`KEY_COLUMN_USAGE` k
                   JOIN `information_schema`.`REFERENTIAL_CONSTRAINTS` r
                     ON r.`CONSTRAINT_NAME`   = k.`CONSTRAINT_NAME`
                    AND r.`CONSTRAINT_SCHEMA` = k.`TABLE_SCHEMA`
                   JOIN `information_schema`.`COLUMNS` col
                     ON col.`TABLE_SCHEMA` = k.`TABLE_SCHEMA`
                    AND col.`TABLE_NAME`   = k.`TABLE_NAME`
                    AND col.`COLUMN_NAME`  = k.`COLUMN_NAME`
                  WHERE k.`TABLE_SCHEMA`         = DATABASE()
                    AND k.`REFERENCED_TABLE_NAME` = 'users'
                    AND r.`DELETE_RULE` IN ('RESTRICT', 'NO ACTION')"
            );
        } catch (\Throwable $e) {
            error_log('[UserModel] could not inspect foreign keys: ' . $e->getMessage());
            return $refs = [];
        }

        $refs = array_map(
            static fn (array $row): array => [
                'table'    => (string) $row['t'],
                'column'   => (string) $row['c'],
                'nullable' => strtoupper((string) $row['n']) === 'YES',
            ],
            $rows
        );

        return $refs;
    }

    /**
     * How many games would need a new owner before this account can be deleted.
     */
    public function countGamesCreatedBy(int $userId): int
    {
        return (int) $this->fetchScalar(
            "SELECT COUNT(*) FROM `games` WHERE `created_by` = :id",
            [':id' => $userId]
        );
    }

    // ── Uniqueness checks ─────────────────────────────────────────────────────

    public function usernameExists(string $username, ?int $excludeId = null): bool
    {
        $sql      = "SELECT COUNT(*) FROM `users` WHERE LOWER(`username`) = LOWER(:u)";
        $bindings = [':u' => $username];

        if ($excludeId !== null) {
            $sql          .= " AND `id` != :id";
            $bindings[':id'] = $excludeId;
        }

        return (int) $this->fetchScalar($sql, $bindings) > 0;
    }

    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        $sql      = "SELECT COUNT(*) FROM `users` WHERE LOWER(`email`) = LOWER(:e)";
        $bindings = [':e' => $email];

        if ($excludeId !== null) {
            $sql          .= " AND `id` != :id";
            $bindings[':id'] = $excludeId;
        }

        return (int) $this->fetchScalar($sql, $bindings) > 0;
    }

    // ── Abandon / penalty tracking ────────────────────────────────────────────

    /**
     * Return the abandon-related fields for a user.
     *
     * @return array{abandon_count:int, abandon_penalty_until:?string,
     *               penalty_max_active:?int, penalty_max_create:?int}
     */
    public function getAbandonStats(int $userId): array
    {
        $row = $this->fetchOne(
            "SELECT `abandon_count`, `abandon_penalty_until`,
                    `penalty_max_active`, `penalty_max_create`
             FROM `users` WHERE `id` = :id LIMIT 1",
            [':id' => $userId]
        );

        return $row ?? [
            'abandon_count'         => 0,
            'abandon_penalty_until' => null,
            'penalty_max_active'    => null,
            'penalty_max_create'    => null,
        ];
    }

    /**
     * Increment abandon_count and, if the new count meets or exceeds
     * $penaltyThreshold, activate a penalty for $penaltyDays days.
     *
     * @param int $penaltyThreshold  Abandon count that triggers penalty
     * @param int $penaltyDays       How many days the penalty lasts
     * @param int $penaltyMaxActive  Max active games during penalty
     * @param int $penaltyMaxCreate  Max created games during penalty
     * @return array{newCount:int, penaltyApplied:bool, penaltyUntil:?string}
     */
    public function recordAbandon(
        int $userId,
        int $penaltyThreshold,
        int $penaltyDays,
        int $penaltyMaxActive,
        int $penaltyMaxCreate
    ): array {
        // Atomically increment
        $this->execute(
            "UPDATE `users` SET `abandon_count` = `abandon_count` + 1 WHERE `id` = :id",
            [':id' => $userId]
        );

        $stats    = $this->getAbandonStats($userId);
        $newCount = (int)$stats['abandon_count'];

        $penaltyApplied = false;
        $penaltyUntil   = null;

        // Apply or extend penalty whenever count >= threshold
        if ($newCount >= $penaltyThreshold) {
            $penaltyUntil   = date('Y-m-d H:i:s', strtotime("+{$penaltyDays} days"));
            $penaltyApplied = true;

            $this->update('users', [
                'abandon_penalty_until' => $penaltyUntil,
                'penalty_max_active'    => $penaltyMaxActive,
                'penalty_max_create'    => $penaltyMaxCreate,
            ], '`id` = :id', [':id' => $userId]);
        }

        return [
            'newCount'       => $newCount,
            'penaltyApplied' => $penaltyApplied,
            'penaltyUntil'   => $penaltyUntil,
        ];
    }

    /**
     * Check whether the user is currently under an abandon penalty.
     * Auto-expires the penalty if the window has passed.
     *
     * @return array{active:bool, until:?string,
     *               maxActive:?int, maxCreate:?int}
     */
    public function getActivePenalty(int $userId): array
    {
        $stats = $this->getAbandonStats($userId);

        if ($stats['abandon_penalty_until'] === null) {
            return ['active' => false, 'until' => null,
                    'maxActive' => null, 'maxCreate' => null];
        }

        $now   = time();
        $until = strtotime($stats['abandon_penalty_until']);

        if ($until !== false && $until <= $now) {
            // Penalty window has expired — clear it
            $this->update('users', [
                'abandon_penalty_until' => null,
                'penalty_max_active'    => null,
                'penalty_max_create'    => null,
            ], '`id` = :id', [':id' => $userId]);

            return ['active' => false, 'until' => null,
                    'maxActive' => null, 'maxCreate' => null];
        }

        return [
            'active'    => true,
            'until'     => $stats['abandon_penalty_until'],
            'maxActive' => $stats['penalty_max_active'] !== null
                           ? (int)$stats['penalty_max_active'] : null,
            'maxCreate' => $stats['penalty_max_create'] !== null
                           ? (int)$stats['penalty_max_create'] : null,
        ];
    }

    /**
     * Return all admin users who have verified email addresses.
     * Used to send admin notification emails.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getAdmins(): array
    {
        return $this->fetchAll(
            "SELECT `id`, `username`, `email`
             FROM   `users`
             WHERE  `is_admin` = 1
               AND  `email_verified_at` IS NOT NULL
               AND  `is_active` = 1
             ORDER BY `id` ASC"
        );
    }
}
