-- ============================================================
-- Migration 002 — Registration integrity
--
-- Fixes the conditions that allowed invalid / unverifiable user
-- rows to accumulate in the users table.
--
--   1. login_attempts can now distinguish login from registration
--      attempts, so the registration rate limit is actually able to
--      see the events it is meant to throttle.
--   2. users.is_active defaults to 0, matching the application, so a
--      row created outside AuthController is not immediately usable.
--   3. Existing junk is cleaned up and the safety indexes added.
--
-- Safe to re-run: every statement is guarded or idempotent.
-- Take a backup before running the DELETE section.
-- ============================================================

SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- ------------------------------------------------------------
-- 1. Distinguish rate-limited actions
-- ------------------------------------------------------------
SET @col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'login_attempts'
       AND COLUMN_NAME  = 'action'
);
SET @sql := IF(@col = 0,
    'ALTER TABLE `login_attempts`
        ADD COLUMN `action` ENUM(''login'',''register'') NOT NULL DEFAULT ''login''
            COMMENT ''Which rate-limited action this attempt belongs to''
        AFTER `ip_address`',
    'SELECT "login_attempts.action already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'login_attempts'
       AND INDEX_NAME   = 'idx_la_ip_action_time'
);
SET @sql := IF(@idx = 0,
    'ALTER TABLE `login_attempts`
        ADD KEY `idx_la_ip_action_time` (`ip_address`, `action`, `attempted_at`)',
    'SELECT "idx_la_ip_action_time already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 2. Fail-safe default for is_active
--    The application always passes 0 explicitly; the column default
--    of 1 meant any row inserted by hand, by a seed, or by a restore
--    was immediately loginable.
-- ------------------------------------------------------------
ALTER TABLE `users`
    MODIFY `is_active` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'Set to 1 only after email verification';

-- ------------------------------------------------------------
-- 3. Index supporting the unverified-account purge
-- ------------------------------------------------------------
SET @idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'users'
       AND INDEX_NAME   = 'idx_users_unverified'
);
SET @sql := IF(@idx = 0,
    'ALTER TABLE `users`
        ADD KEY `idx_users_unverified` (`is_active`, `email_verified_at`, `created_at`)',
    'SELECT "idx_users_unverified already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 4. One-off cleanup of accounts stranded by the old code
--    Review before running in production:
--
--    SELECT id, username, email, created_at
--      FROM users
--     WHERE is_active = 0
--       AND email_verified_at IS NULL
--       AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY);
--
--    Uncomment to execute. email_verification rows cascade.
-- ------------------------------------------------------------
-- DELETE FROM `users`
--  WHERE `is_active` = 0
--    AND `email_verified_at` IS NULL
--    AND `created_at` < DATE_SUB(NOW(), INTERVAL 7 DAY);
