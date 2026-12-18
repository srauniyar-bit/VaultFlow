<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Returns a shared PDO connection and ensures the database and tables exist.
 */
function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $serverDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, $options);

    // Ensure database exists
    $dbName = str_replace('`', '', DB_NAME);
    $serverPdo->exec(
        "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );

    $dbDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dbDsn, DB_USER, DB_PASS, $options);

    initializeDatabaseSchema($pdo);

    return $pdo;
}

/**
 * Creates required tables and seeds default categories if missing.
 */
function initializeDatabaseSchema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `categories` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(80) NOT NULL,
            `slug` VARCHAR(80) NOT NULL,
            `color` VARCHAR(20) NOT NULL DEFAULT '#6366f1',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_categories_slug` (`slug`),
            UNIQUE KEY `uniq_categories_name` (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `files` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `original_name` VARCHAR(255) NOT NULL,
            `stored_name` VARCHAR(255) NOT NULL,
            `file_extension` VARCHAR(16) NOT NULL,
            `mime_type` VARCHAR(127) NOT NULL,
            `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `category_id` INT UNSIGNED NULL,
            `is_favorite` TINYINT(1) NOT NULL DEFAULT 0,
            `folder_id` INT UNSIGNED NULL DEFAULT NULL,
            `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
            `deleted_at` TIMESTAMP NULL DEFAULT NULL,
            `original_folder_id` INT UNSIGNED NULL DEFAULT NULL,
            `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_files_stored_name` (`stored_name`),
            KEY `idx_files_original_name` (`original_name`),
            KEY `idx_files_extension` (`file_extension`),
            KEY `idx_files_category` (`category_id`),
            KEY `idx_files_favorite` (`is_favorite`),
            KEY `idx_files_folder` (`folder_id`),
            KEY `idx_files_deleted` (`is_deleted`),
            KEY `idx_files_deleted_at` (`deleted_at`),
            KEY `idx_files_uploaded_at` (`uploaded_at`),
            CONSTRAINT `fk_files_category`
                FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
                ON DELETE SET NULL
                ON UPDATE CASCADE,
            CONSTRAINT `fk_files_folder`
                FOREIGN KEY (`folder_id`) REFERENCES `folders` (`id`)
                ON DELETE SET NULL
                ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    applyStage1Migrations($pdo);

    $count = (int) $pdo->query("SELECT COUNT(*) FROM `categories`")->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO `categories` (`name`, `slug`, `color`) VALUES (?, ?, ?)");
        $defaults = [
            ['Documents', 'documents', '#3b82f6'],
            ['Images', 'images', '#10b981'],
            ['Archives', 'archives', '#f59e0b'],
            ['Work', 'work', '#6366f1'],
            ['Personal', 'personal', '#ec4899'],
            ['Other', 'other', '#64748b'],
        ];
        foreach ($defaults as $cat) {
            $stmt->execute($cat);
        }
    }
}

/**
 * Safely adds Stage 1 columns to pre-existing `files` tables (idempotent).
 */
function applyStage1Migrations(PDO $pdo): void
{
    $existingCols = $pdo->query("
        SELECT COLUMN_NAME
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'files'
    ")->fetchAll(PDO::FETCH_COLUMN);

    $colSet = array_flip($existingCols);

    if (!isset($colSet['is_favorite'])) {
        $pdo->exec("ALTER TABLE `files` ADD COLUMN `is_favorite` TINYINT(1) NOT NULL DEFAULT 0 AFTER `category_id`");
        $pdo->exec("ALTER TABLE `files` ADD KEY `idx_files_favorite` (`is_favorite`)");
    }

    if (!isset($colSet['folder_id'])) {
        $pdo->exec("ALTER TABLE `files` ADD COLUMN `folder_id` INT UNSIGNED NULL DEFAULT NULL AFTER `is_favorite`");
        $pdo->exec("ALTER TABLE `files` ADD KEY `idx_files_folder` (`folder_id`)");
        $pdo->exec("
            ALTER TABLE `files`
            ADD CONSTRAINT `fk_files_folder`
            FOREIGN KEY (`folder_id`) REFERENCES `folders` (`id`)
            ON DELETE SET NULL
            ON UPDATE CASCADE
        ");
    }

    if (!isset($colSet['is_deleted'])) {
        $pdo->exec("ALTER TABLE `files` ADD COLUMN `is_deleted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `folder_id`");
        $pdo->exec("ALTER TABLE `files` ADD KEY `idx_files_deleted` (`is_deleted`)");
    }

    if (!isset($colSet['deleted_at'])) {
        $pdo->exec("ALTER TABLE `files` ADD COLUMN `deleted_at` TIMESTAMP NULL DEFAULT NULL AFTER `is_deleted`");
        $pdo->exec("ALTER TABLE `files` ADD KEY `idx_files_deleted_at` (`deleted_at`)");
    }

    if (!isset($colSet['original_folder_id'])) {
        $pdo->exec("ALTER TABLE `files` ADD COLUMN `original_folder_id` INT UNSIGNED NULL DEFAULT NULL AFTER `deleted_at`");
    }
}
