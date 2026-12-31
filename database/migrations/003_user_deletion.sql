-- ============================================================
-- Migration 003 — User deletion
--
-- Deleting an account through the admin User Management screen
-- failed with:
--
--   SQLSTATE[23000]: Integrity constraint violation: 1451
--   Cannot delete or update a parent row: a foreign key constraint
--   fails (`games`, CONSTRAINT `fk_games_created_by` ...)
--
-- Three foreign keys pointing at `users` had no ON DELETE rule, so
-- MySQL blocked the delete and the raw PDO error reached the browser
-- as a 500.
--
-- The application now resolves these references itself before the
-- delete (games are transferred to the acting admin, seats in running
-- games go to the computer player). This migration makes the schema
-- agree with that behaviour so the two nullable columns can never
-- block a delete again:
--
--   game_players.user_id     -> ON DELETE SET NULL
--   game_settings.updated_by -> ON DELETE SET NULL
--
-- games.created_by is deliberately left restrictive: it is NOT NULL,
-- a game must always have an owner, and the application chooses who
-- inherits it rather than the database silently discarding it.
--
-- Safe to re-run: every statement is guarded.
-- ============================================================

SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- ------------------------------------------------------------
-- 1. game_players.user_id — a seat outlives the account
--    (player_name is kept on the row, so history stays readable)
-- ------------------------------------------------------------
SET @rule := (
    SELECT r.DELETE_RULE
      FROM information_schema.REFERENTIAL_CONSTRAINTS r
     WHERE r.CONSTRAINT_SCHEMA = DATABASE()
       AND r.TABLE_NAME        = 'game_players'
       AND r.CONSTRAINT_NAME   = 'fk_gp_user_id'
);
SET @sql := IF(@rule IS NULL OR @rule = 'SET NULL',
    'SELECT "fk_gp_user_id already correct or absent"',
    'ALTER TABLE `game_players` DROP FOREIGN KEY `fk_gp_user_id`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*)
      FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME        = 'game_players'
       AND CONSTRAINT_NAME   = 'fk_gp_user_id'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `game_players`
        ADD CONSTRAINT `fk_gp_user_id`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT "fk_gp_user_id unchanged"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 2. game_settings.updated_by — attribution only
-- ------------------------------------------------------------
SET @rule := (
    SELECT r.DELETE_RULE
      FROM information_schema.REFERENTIAL_CONSTRAINTS r
     WHERE r.CONSTRAINT_SCHEMA = DATABASE()
       AND r.TABLE_NAME        = 'game_settings'
       AND r.CONSTRAINT_NAME   = 'fk_gs_updated_by'
);
SET @sql := IF(@rule IS NULL OR @rule = 'SET NULL',
    'SELECT "fk_gs_updated_by already correct or absent"',
    'ALTER TABLE `game_settings` DROP FOREIGN KEY `fk_gs_updated_by`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*)
      FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME        = 'game_settings'
       AND CONSTRAINT_NAME   = 'fk_gs_updated_by'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `game_settings`
        ADD CONSTRAINT `fk_gs_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT "fk_gs_updated_by unchanged"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 3. Report anything that would still block a deletion
-- ------------------------------------------------------------
SELECT k.TABLE_NAME AS `table`, k.COLUMN_NAME AS `column`,
       'blocks user deletion until reassigned' AS `note`
  FROM information_schema.KEY_COLUMN_USAGE k
  JOIN information_schema.REFERENTIAL_CONSTRAINTS r
    ON r.CONSTRAINT_NAME   = k.CONSTRAINT_NAME
   AND r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA
 WHERE k.TABLE_SCHEMA          = DATABASE()
   AND k.REFERENCED_TABLE_NAME = 'users'
   AND r.DELETE_RULE IN ('RESTRICT', 'NO ACTION');
