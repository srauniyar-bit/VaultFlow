<?php
declare(strict_types=1);

// Application configuration
define('APP_NAME', 'VaultFlow — File Management System');

// Database configuration (Laragon default: root with empty password)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'file_manager');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Storage configuration
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_DIR', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('MAX_FILE_SIZE', 25 * 1024 * 1024); // 25 MB per file
define('STORAGE_QUOTA_BYTES', 1024 * 1024 * 1024); // 1 GB display quota

// Allowed file extensions and accepted MIME types
define('ALLOWED_EXTENSIONS', [
    'pdf'  => ['application/pdf'],
    'docx' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip',
        'application/x-zip-compressed',
        'application/octet-stream',
    ],
    'txt'  => [
        'text/plain',
        'inode/x-empty',
        'application/x-empty',
        'application/octet-stream',
    ],
    'jpg'  => ['image/jpeg', 'image/pjpeg'],
    'jpeg' => ['image/jpeg', 'image/pjpeg'],
    'png'  => ['image/png'],
    'zip'  => [
        'application/zip',
        'application/x-zip-compressed',
        'multipart/x-zip',
        'application/octet-stream',
    ],
]);

// Extensions that support in-browser preview
define('PREVIEWABLE_EXTENSIONS', ['pdf', 'jpg', 'jpeg', 'png', 'txt']);
