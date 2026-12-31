-- ============================================================
-- Santa Paravia and Fiumaccio — Full Database Schema
-- MySQL 8.0+ / InnoDB / UTF8MB4
--
-- Consolidated from initial schema + migrations 001–007.
-- Run this file on a fresh database to create the complete schema.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- ============================================================
-- users
-- ============================================================
CREATE TABLE IF NOT EXISTS `users` (
    `id`                    BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `username`              VARCHAR(50)         NOT NULL,
    `email`                 VARCHAR(255)        NOT NULL,
    `email_secondary`       VARCHAR(255)        NULL DEFAULT NULL,
    `email_verified_at`     TIMESTAMP           NULL DEFAULT NULL,
    `email_verify_token`    VARCHAR(128)        NULL DEFAULT NULL,
    `email_verify_expires`  TIMESTAMP           NULL DEFAULT NULL,
    `password_hash`         VARCHAR(255)        NOT NULL,
    `real_name`             VARCHAR(100)        NOT NULL,
    `date_of_birth`         DATE                NOT NULL,
    `is_admin`              TINYINT(1)          NOT NULL DEFAULT 0,
    `is_active`             TINYINT(1)          NOT NULL DEFAULT 0
                                COMMENT 'Set to 1 only after email verification',
    `on_vacation`           TINYINT(1)          NOT NULL DEFAULT 0,
    `vacation_since`        TIMESTAMP           NULL DEFAULT NULL,
    `auto_add_to_games`     TINYINT(1)          NOT NULL DEFAULT 0,
    `abandon_count`         SMALLINT UNSIGNED   NOT NULL DEFAULT 0
                                COMMENT 'Lifetime count of multiplayer game abandons',
    `abandon_penalty_until` TIMESTAMP           NULL DEFAULT NULL
                                COMMENT 'If NOT NULL, penalty is active until this datetime',
    `penalty_max_active`    TINYINT UNSIGNED    NULL DEFAULT NULL
                                COMMENT 'Override: max active games while under penalty (NULL = use global setting)',
    `penalty_max_create`    TINYINT UNSIGNED    NULL DEFAULT NULL
                                COMMENT 'Override: max games player may create while under penalty (NULL = no create restriction)',
    `email_notify_freq`     ENUM('immediate','daily','weekly','never') NOT NULL DEFAULT 'immediate',
    `mfa_enabled`           TINYINT(1)          NOT NULL DEFAULT 0,
    `mfa_secret`            VARCHAR(255)        NULL DEFAULT NULL COMMENT 'AES-256 encrypted TOTP secret',
    `created_at`            TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`            TIMESTAMP           NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    `last_login_at`         TIMESTAMP           NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_is_active` (`is_active`),
    KEY `idx_users_auto_add` (`auto_add_to_games`),
    KEY `idx_users_unverified` (`is_active`, `email_verified_at`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- email_verification
-- ============================================================
CREATE TABLE IF NOT EXISTS `email_verification` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `user_id`       BIGINT UNSIGNED     NOT NULL,
    `token`         VARCHAR(128)        NOT NULL,
    `type`          ENUM('register','password_reset','email_change') NOT NULL,
    `expires_at`    TIMESTAMP           NOT NULL,
    `used_at`       TIMESTAMP           NULL DEFAULT NULL,
    `created_at`    TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_email_verification_token` (`token`),
    KEY `idx_ev_user_id` (`user_id`),
    KEY `idx_ev_type` (`type`),
    CONSTRAINT `fk_ev_user_id`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- mfa_backup_codes
-- ============================================================
CREATE TABLE IF NOT EXISTS `mfa_backup_codes` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `user_id`       BIGINT UNSIGNED     NOT NULL,
    `code_hash`     VARCHAR(255)        NOT NULL,
    `used_at`       TIMESTAMP           NULL DEFAULT NULL,
    `created_at`    TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_mbc_user_id` (`user_id`),
    CONSTRAINT `fk_mbc_user_id`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- friends
-- ============================================================
CREATE TABLE IF NOT EXISTS `friends` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `requester_id`  BIGINT UNSIGNED     NOT NULL,
    `addressee_id`  BIGINT UNSIGNED     NOT NULL,
    `status`        ENUM('pending','accepted','declined','blocked') NOT NULL DEFAULT 'pending',
    `created_at`    TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP           NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_friends_pair` (`requester_id`, `addressee_id`),
    KEY `idx_friends_addressee` (`addressee_id`),
    KEY `idx_friends_status` (`status`),
    CONSTRAINT `fk_friends_requester`
        FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_friends_addressee`
        FOREIGN KEY (`addressee_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- invitations
-- ============================================================
CREATE TABLE IF NOT EXISTS `invitations` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `sender_id`     BIGINT UNSIGNED     NOT NULL,
    `email`         VARCHAR(255)        NOT NULL,
    `token`         VARCHAR(128)        NOT NULL,
    `expires_at`    TIMESTAMP           NOT NULL,
    `accepted_at`   TIMESTAMP           NULL DEFAULT NULL,
    `created_at`    TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_invitations_token` (`token`),
    KEY `idx_inv_sender_id` (`sender_id`),
    KEY `idx_inv_email` (`email`),
    CONSTRAINT `fk_inv_sender_id`
        FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- games
-- ============================================================
CREATE TABLE IF NOT EXISTS `games` (
    `id`                    BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `name`                  VARCHAR(100)        NOT NULL,
    `status`                ENUM('pending','active','completed','abandoned','stuck') NOT NULL DEFAULT 'pending',
    `current_year`          SMALLINT UNSIGNED   NOT NULL DEFAULT 1400,
    `current_player_slot`   TINYINT UNSIGNED    NOT NULL DEFAULT 1,
    `turn_started_at`       TIMESTAMP           NULL DEFAULT NULL,
    `created_by`            BIGINT UNSIGNED     NOT NULL,
    `winner_slot`           TINYINT UNSIGNED    NULL DEFAULT NULL,
    `ended_at`              TIMESTAMP           NULL DEFAULT NULL,
    `created_at`            TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`            TIMESTAMP           NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_games_status` (`status`),
    KEY `idx_games_created_by` (`created_by`),
    CONSTRAINT `fk_games_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- game_players
-- ============================================================
CREATE TABLE IF NOT EXISTS `game_players` (
    `id`                    BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `game_id`               BIGINT UNSIGNED     NOT NULL,
    `user_id`               BIGINT UNSIGNED     NULL DEFAULT NULL COMMENT 'NULL for computer player',
    `slot`                  TINYINT UNSIGNED    NOT NULL COMMENT '1-6',
    `player_name`           VARCHAR(100)        NOT NULL,
    `city_state_name`       VARCHAR(100)        NOT NULL DEFAULT 'Molinetto',
    `sex`                   ENUM('male','female') NOT NULL,
    `title`                 VARCHAR(30)         NOT NULL DEFAULT 'Sir',
    `title_level`           TINYINT UNSIGNED    NOT NULL DEFAULT 1 COMMENT '1=Sir/Lady..8=King/Queen',
    `is_computer`           TINYINT(1)          NOT NULL DEFAULT 0,
    `status`                ENUM('active','dead','bankrupt','conquered','winner') NOT NULL DEFAULT 'active',
    `eliminated_year`       SMALLINT UNSIGNED   NULL DEFAULT NULL,
    `elimination_reason`    VARCHAR(50)         NULL DEFAULT NULL,
    `year_of_death`         SMALLINT UNSIGNED   NOT NULL DEFAULT 1440,
    `treasury`              INT                 NOT NULL DEFAULT 1000,
    `land`                  INT UNSIGNED        NOT NULL DEFAULT 10000,
    `grain`                 INT UNSIGNED        NOT NULL DEFAULT 5000,
    `grain_reserve`         INT UNSIGNED        NOT NULL DEFAULT 5000,
    `serfs`                 INT UNSIGNED        NOT NULL DEFAULT 2000,
    `soldiers`              INT UNSIGNED        NOT NULL DEFAULT 25,
    `merchants`             INT UNSIGNED        NOT NULL DEFAULT 25,
    `nobles`                INT UNSIGNED        NOT NULL DEFAULT 4,
    `clergy`                INT UNSIGNED        NOT NULL DEFAULT 5,
    `markets`               INT UNSIGNED        NOT NULL DEFAULT 5,
    `woolen_mills_pct`      DECIMAL(5,2)        NOT NULL DEFAULT 5.00,
    `palace_level_pct`      DECIMAL(5,2)        NOT NULL DEFAULT 25.00,
    `cathedral_level_pct`   DECIMAL(5,2)        NOT NULL DEFAULT 10.00,
    `customs_tax`           TINYINT UNSIGNED    NOT NULL DEFAULT 25,
    `sales_tax`             TINYINT UNSIGNED    NOT NULL DEFAULT 15,
    `income_tax`            TINYINT UNSIGNED    NOT NULL DEFAULT 10,
    `justice_level`         TINYINT UNSIGNED    NOT NULL DEFAULT 2 COMMENT '1=VeryFair 2=Moderate 3=Harsh 4=Outrageous',
    `turn_deadline`         TIMESTAMP           NULL DEFAULT NULL,
    `pending_harvest_wi`    TINYINT UNSIGNED    NULL DEFAULT NULL
                                COMMENT 'Weather table index (0-8) rolled at turn start; NULL when no turn in progress',
    `pending_harvest_rp`    TINYINT UNSIGNED    NULL DEFAULT NULL
                                COMMENT 'Rat percentage (0-50) rolled at turn start; NULL when no turn in progress',
    `joined_at`             TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`            TIMESTAMP           NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_game_players_slot` (`game_id`, `slot`),
    KEY `idx_gp_user_id` (`user_id`),
    KEY `idx_gp_status` (`status`),
    KEY `idx_gp_is_computer` (`is_computer`),
    CONSTRAINT `fk_gp_game_id`
        FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_gp_user_id`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- turn_history
-- ============================================================
CREATE TABLE IF NOT EXISTS `turn_history` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `game_id`       BIGINT UNSIGNED     NOT NULL,
    `player_slot`   TINYINT UNSIGNED    NOT NULL,
    `game_year`     SMALLINT UNSIGNED   NOT NULL,
    `turn_data`     JSON                NOT NULL COMMENT 'Full snapshot of decisions',
    `outcomes`      JSON                NOT NULL COMMENT 'Calculated outcomes',
    `started_at`    TIMESTAMP           NOT NULL,
    `completed_at`  TIMESTAMP           NULL DEFAULT NULL,
    `timed_out`     TINYINT(1)          NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_th_game_id` (`game_id`),
    KEY `idx_th_player_slot` (`player_slot`),
    KEY `idx_th_game_year` (`game_year`),
    CONSTRAINT `fk_th_game_id`
        FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- game_settings  (singleton row: id = 1)
-- ============================================================
CREATE TABLE IF NOT EXISTS `game_settings` (
    `id`                            TINYINT UNSIGNED    NOT NULL DEFAULT 1,
    `max_active_games_per_player`   TINYINT UNSIGNED    NOT NULL DEFAULT 5,
    `days_before_turn_start_timeout` TINYINT UNSIGNED   NOT NULL DEFAULT 7,
    `days_to_complete_turn_timeout` TINYINT UNSIGNED    NOT NULL DEFAULT 3,
    `min_human_players`             TINYINT UNSIGNED    NOT NULL DEFAULT 1,
    `abandon_warn_threshold`        TINYINT UNSIGNED    NOT NULL DEFAULT 2
                                        COMMENT 'Abandons before first warning is shown',
    `abandon_penalty_threshold`     TINYINT UNSIGNED    NOT NULL DEFAULT 3
                                        COMMENT 'Abandons that trigger a penalty',
    `abandon_penalty_days`          TINYINT UNSIGNED    NOT NULL DEFAULT 30
                                        COMMENT 'Days the penalty remains active',
    `abandon_penalty_max_active`    TINYINT UNSIGNED    NOT NULL DEFAULT 2
                                        COMMENT 'Max active games allowed during penalty period',
    `abandon_penalty_max_create`    TINYINT UNSIGNED    NOT NULL DEFAULT 1
                                        COMMENT 'Max games a penalised player may create',
    `notify_admin_on_register`      TINYINT(1) UNSIGNED NOT NULL DEFAULT 1
                                        COMMENT '1 = email all admin users when a new player registers',
    `updated_at`                    TIMESTAMP           NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    `updated_by`                    BIGINT UNSIGNED     NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_gs_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed the singleton settings row
INSERT INTO `game_settings` (
    `id`,
    `max_active_games_per_player`,
    `days_before_turn_start_timeout`,
    `days_to_complete_turn_timeout`,
    `min_human_players`,
    `abandon_warn_threshold`,
    `abandon_penalty_threshold`,
    `abandon_penalty_days`,
    `abandon_penalty_max_active`,
    `abandon_penalty_max_create`,
    `notify_admin_on_register`
) VALUES (
    1, 5, 7, 3, 1, 2, 3, 30, 2, 1, 1
) ON DUPLICATE KEY UPDATE `id` = `id`;

-- ============================================================
-- email_queue
-- ============================================================
CREATE TABLE IF NOT EXISTS `email_queue` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `to_email`      VARCHAR(255)        NOT NULL,
    `to_name`       VARCHAR(100)        NULL DEFAULT NULL,
    `subject`       VARCHAR(255)        NOT NULL,
    `body_html`     TEXT                NOT NULL,
    `body_text`     TEXT                NULL DEFAULT NULL,
    `status`        ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    `attempts`      TINYINT UNSIGNED    NOT NULL DEFAULT 0,
    `scheduled_at`  TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `sent_at`       TIMESTAMP           NULL DEFAULT NULL,
    `error`         TEXT                NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_eq_status` (`status`),
    KEY `idx_eq_scheduled_at` (`scheduled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- audit_log
-- ============================================================
CREATE TABLE IF NOT EXISTS `audit_log` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `user_id`       BIGINT UNSIGNED     NULL DEFAULT NULL,
    `action`        VARCHAR(100)        NOT NULL,
    `target_type`   VARCHAR(50)         NULL DEFAULT NULL,
    `target_id`     BIGINT UNSIGNED     NULL DEFAULT NULL,
    `ip_address`    VARCHAR(45)         NULL DEFAULT NULL,
    `user_agent`    VARCHAR(500)        NULL DEFAULT NULL,
    `metadata`      JSON                NULL DEFAULT NULL,
    `created_at`    TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_al_user_id` (`user_id`),
    KEY `idx_al_action` (`action`),
    KEY `idx_al_created_at` (`created_at`),
    CONSTRAINT `fk_al_user_id`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- sessions
-- ============================================================
CREATE TABLE IF NOT EXISTS `sessions` (
    `id`                VARCHAR(128)        NOT NULL,
    `user_id`           BIGINT UNSIGNED     NULL DEFAULT NULL,
    `ip_address`        VARCHAR(45)         NULL DEFAULT NULL,
    `user_agent_hash`   VARCHAR(64)         NULL DEFAULT NULL COMMENT 'SHA-256 of UA string',
    `mfa_verified`      TINYINT(1)          NOT NULL DEFAULT 0,
    `data`              BLOB                NULL DEFAULT NULL,
    `last_activity`     TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_at`        TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sessions_user_id` (`user_id`),
    KEY `idx_sessions_last_activity` (`last_activity`),
    CONSTRAINT `fk_sessions_user_id`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- login_attempts  (rate limiting)
-- ============================================================
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`            BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `ip_address`    VARCHAR(45)         NOT NULL,
    `action`        ENUM('login','register') NOT NULL DEFAULT 'login'
                        COMMENT 'Which rate-limited action this attempt belongs to',
    `attempted_at`  TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_la_ip` (`ip_address`),
    KEY `idx_la_attempted_at` (`attempted_at`),
    KEY `idx_la_ip_action_time` (`ip_address`, `action`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- known_issues  (public support page)
-- ============================================================
CREATE TABLE IF NOT EXISTS `known_issues` (
    `id`          INT UNSIGNED        NOT NULL AUTO_INCREMENT,
    `title`       VARCHAR(200)        NOT NULL                    COMMENT 'Short headline shown publicly',
    `description` TEXT                NULL                        COMMENT 'Optional longer explanation (plain text)',
    `severity`    ENUM('low','medium','high','critical')
                                      NOT NULL DEFAULT 'medium'   COMMENT 'Visual badge colour',
    `status`      ENUM('open','investigating','resolved')
                                      NOT NULL DEFAULT 'open'     COMMENT 'Current state',
    `sort_order`  SMALLINT UNSIGNED   NOT NULL DEFAULT 0          COMMENT 'Lower = shown first',
    `created_at`  TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP           NOT NULL DEFAULT CURRENT_TIMESTAMP
                                               ON UPDATE CURRENT_TIMESTAMP,
    `resolved_at` TIMESTAMP           NULL DEFAULT NULL           COMMENT 'Set when status → resolved',
    PRIMARY KEY (`id`),
    KEY `idx_known_issues_status` (`status`),
    KEY `idx_known_issues_sort`   (`sort_order`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Known bugs / outages displayed on the public support page';

SET FOREIGN_KEY_CHECKS = 1;
