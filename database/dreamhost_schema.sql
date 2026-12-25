-- ==========================================================
-- Cadence MySQL Schema for Dreamhost VPS Deployment
-- MySQL 8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4)
-- Table Prefix: cadence_
-- ==========================================================

CREATE TABLE IF NOT EXISTS `cadence_tenants` (
    `id` VARCHAR(36) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `settings` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cadence_users` (
    `id` VARCHAR(36) NOT NULL,
    `email` VARCHAR(191) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `display_name` VARCHAR(100) NOT NULL,
    `avatar_color` VARCHAR(20) DEFAULT '#10b981',
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cadence_tenant_users` (
    `tenant_id` VARCHAR(36) NOT NULL,
    `user_id` VARCHAR(36) NOT NULL,
    `role` VARCHAR(20) NOT NULL DEFAULT 'member',
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`tenant_id`, `user_id`),
    KEY `idx_cadence_tu_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cadence_tenant_invites` (
    `id` VARCHAR(36) NOT NULL,
    `tenant_id` VARCHAR(36) NOT NULL,
    `invite_code` VARCHAR(32) NOT NULL UNIQUE,
    `email` VARCHAR(191) NULL,
    `created_by` VARCHAR(36) NOT NULL,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cadence_invites_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cadence_categories` (
    `id` VARCHAR(36) NOT NULL,
    `tenant_id` VARCHAR(36) NOT NULL,
    `name` VARCHAR(50) NOT NULL,
    `color` VARCHAR(30) DEFAULT 'emerald',
    `icon` VARCHAR(50) DEFAULT 'tag',
    `sort_order` INT DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cadence_cats_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cadence_tasks` (
    `id` VARCHAR(36) NOT NULL,
    `tenant_id` VARCHAR(36) NOT NULL,
    `assigned_user_id` VARCHAR(36) NULL,
    `category_id` VARCHAR(36) NULL,
    `title` VARCHAR(120) NOT NULL,
    `cadence_days` DECIMAL(8,2) NOT NULL,
    `estimated_minutes` INT NOT NULL DEFAULT 15,
    `importance_weight` DECIMAL(3,2) NOT NULL DEFAULT 1.00,
    `last_completed_at` DATETIME NULL,
    `last_completed_by_user_id` VARCHAR(36) NULL,
    `snoozed_until` DATETIME NULL,
    `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cadence_tasks_tenant_arch` (`tenant_id`, `is_archived`),
    KEY `idx_cadence_tasks_assigned` (`tenant_id`, `assigned_user_id`),
    KEY `idx_cadence_tasks_cat` (`tenant_id`, `category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cadence_task_completions` (
    `id` VARCHAR(36) NOT NULL,
    `tenant_id` VARCHAR(36) NOT NULL,
    `task_id` VARCHAR(36) NOT NULL,
    `user_id` VARCHAR(36) NULL,
    `completed_at` DATETIME NOT NULL,
    `entry_type` VARCHAR(20) NOT NULL DEFAULT 'COMPLETED',
    `notes` VARCHAR(280) NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cadence_comp_tenant_task` (`tenant_id`, `task_id`),
    KEY `idx_cadence_comp_user` (`tenant_id`, `user_id`),
    KEY `idx_cadence_comp_date` (`tenant_id`, `completed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cadence_user_sessions` (
    `id` VARCHAR(64) NOT NULL,
    `user_id` VARCHAR(36) NOT NULL,
    `active_tenant_id` VARCHAR(36) NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cadence_sess_user` (`user_id`),
    KEY `idx_cadence_sess_exp` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
