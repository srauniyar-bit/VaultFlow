-- VaultFlow Stage 1 Upgrade Migration (Idempotent)
-- Safe to run multiple times. Never drops tables or deletes existing data.

USE `file_manager`;

-- 1. Create folders table if it does not exist
CREATE TABLE IF NOT EXISTS `folders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `parent_id` INT UNSIGNED NULL DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `original_parent_id` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_folders_parent` (`parent_id`),
  KEY `idx_folders_deleted` (`is_deleted`),
  KEY `idx_folders_name` (`name`),
  CONSTRAINT `fk_folders_parent`
    FOREIGN KEY (`parent_id`) REFERENCES `folders` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Safely add Stage 1 columns to files table if missing
DELIMITER $$

DROP PROCEDURE IF EXISTS `vaultflow_stage1_migrate`$$
CREATE PROCEDURE `vaultflow_stage1_migrate`()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files' AND COLUMN_NAME = 'is_favorite'
    ) THEN
        ALTER TABLE `files` ADD COLUMN `is_favorite` TINYINT(1) NOT NULL DEFAULT 0 AFTER `category_id`;
        ALTER TABLE `files` ADD KEY `idx_files_favorite` (`is_favorite`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files' AND COLUMN_NAME = 'folder_id'
    ) THEN
        ALTER TABLE `files` ADD COLUMN `folder_id` INT UNSIGNED NULL DEFAULT NULL AFTER `is_favorite`;
        ALTER TABLE `files` ADD KEY `idx_files_folder` (`folder_id`);
        ALTER TABLE `files` ADD CONSTRAINT `fk_files_folder`
            FOREIGN KEY (`folder_id`) REFERENCES `folders` (`id`)
            ON DELETE SET NULL
            ON UPDATE CASCADE;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files' AND COLUMN_NAME = 'is_deleted'
    ) THEN
        ALTER TABLE `files` ADD COLUMN `is_deleted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `folder_id`;
        ALTER TABLE `files` ADD KEY `idx_files_deleted` (`is_deleted`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files' AND COLUMN_NAME = 'deleted_at'
    ) THEN
        ALTER TABLE `files` ADD COLUMN `deleted_at` TIMESTAMP NULL DEFAULT NULL AFTER `is_deleted`;
        ALTER TABLE `files` ADD KEY `idx_files_deleted_at` (`deleted_at`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files' AND COLUMN_NAME = 'original_folder_id'
    ) THEN
        ALTER TABLE `files` ADD COLUMN `original_folder_id` INT UNSIGNED NULL DEFAULT NULL AFTER `deleted_at`;
    END IF;
END$$

DELIMITER ;

CALL `vaultflow_stage1_migrate`();
DROP PROCEDURE IF EXISTS `vaultflow_stage1_migrate`;
