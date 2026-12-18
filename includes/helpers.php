<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Ensures a PHP session is active and returns the per-session CSRF token.
 */
function getCsrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verifies the CSRF token from X-CSRF-Token header, POST field, or JSON body.
 */
function verifyCsrfToken(?array $jsonBody = null): void
{
    $expected = getCsrfToken();
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? $_POST['csrf_token']
        ?? ($jsonBody['csrf_token'] ?? '');

    if (!is_string($provided) || $provided === '' || !hash_equals($expected, $provided)) {
        jsonResponse(['success' => false, 'error' => 'Invalid or missing CSRF token. Refresh the page and try again.'], 403);
    }
}

/**
 * Sends a JSON response and terminates execution.
 */
function jsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Ensures the upload directory exists and is writable.
 */
function ensureUploadDirectory(): void
{
    if (!is_dir(UPLOAD_DIR)) {
        if (!mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
            throw new RuntimeException('Unable to create uploads directory.');
        }
    }
}

/**
 * Formats byte count into a human-readable string.
 */
function formatBytes(int $bytes): string
{
    if ($bytes <= 0) {
        return '0 B';
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
    $value = $bytes / (1024 ** $power);
    return ($power === 0 ? (string) $bytes : number_format($value, 2)) . ' ' . $units[$power];
}

/**
 * Sanitizes a filename while preserving its extension.
 */
function sanitizeFilename(string $filename): string
{
    $filename = basename(trim($filename));
    // Remove control chars and Windows-forbidden characters
    $filename = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/', '_', $filename) ?? 'file';
    $filename = preg_replace('/\s+/', ' ', $filename) ?? $filename;
    $filename = trim($filename, ". \t\n\r\0\x0B");

    if ($filename === '' || $filename === '.') {
        return 'untitled';
    }

    if (mb_strlen($filename) > 200) {
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $base = mb_substr($base, 0, 180);
        $filename = $ext !== '' ? "{$base}.{$ext}" : $base;
    }

    return $filename;
}

/**
 * Validates and sanitizes a folder name. Throws InvalidArgumentException if invalid.
 */
function sanitizeFolderName(string $name): string
{
    $name = trim($name);
    if ($name === '' || $name === '.' || $name === '..') {
        throw new InvalidArgumentException('Folder name cannot be empty or "." / "..".');
    }

    if (preg_match('/[\x00-\x1F\x7F<>:"\/\\\\|?*]/', $name)) {
        throw new InvalidArgumentException('Folder name contains invalid characters (< > : " / \\ | ? *).');
    }

    $name = preg_replace('/\s+/', ' ', $name) ?? $name;
    if (mb_strlen($name) > 100) {
        throw new InvalidArgumentException('Folder name must be 100 characters or fewer.');
    }

    return $name;
}

/**
 * Generates a unique display filename in the database within the same folder
 * among active (non-deleted) files so duplicates never collide.
 * Example: report.pdf -> report (1).pdf -> report (2).pdf
 */
function getUniqueDisplayName(PDO $pdo, string $desiredName, ?int $excludeId = null, ?int $folderId = null): string
{
    $desiredName = sanitizeFilename($desiredName);
    $ext = pathinfo($desiredName, PATHINFO_EXTENSION);
    $base = pathinfo($desiredName, PATHINFO_FILENAME);

    $candidate = $desiredName;
    $counter = 1;

    while (true) {
        $sql = 'SELECT COUNT(*) FROM `files` WHERE `original_name` = ? AND `is_deleted` = 0';
        $params = [$candidate];

        if ($folderId === null) {
            $sql .= ' AND `folder_id` IS NULL';
        } else {
            $sql .= ' AND `folder_id` = ?';
            $params[] = $folderId;
        }

        if ($excludeId !== null) {
            $sql .= ' AND `id` != ?';
            $params[] = $excludeId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }

        $candidate = $ext !== '' ? "{$base} ({$counter}).{$ext}" : "{$base} ({$counter})";
        $counter++;
    }
}

/**
 * Returns all descendant folder IDs of a given folder (BFS).
 */
function getDescendantFolderIds(PDO $pdo, int $folderId, ?int $isDeleted = null): array
{
    $descendants = [];
    $queue = [$folderId];
    $visited = [$folderId => true];

    while ($queue) {
        $currentId = array_shift($queue);
        $sql = 'SELECT id FROM folders WHERE parent_id = ?';
        $params = [$currentId];
        if ($isDeleted !== null) {
            $sql .= ' AND is_deleted = ?';
            $params[] = $isDeleted;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $children = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($children as $childId) {
            $cid = (int) $childId;
            if (!isset($visited[$cid])) {
                $visited[$cid] = true;
                $descendants[] = $cid;
                $queue[] = $cid;
            }
        }
    }

    return $descendants;
}

/**
 * Generates a collision-free physical filename for disk storage.
 */
function generateStoredFilename(string $extension): string
{
    $random = bin2hex(random_bytes(16));
    $timestamp = date('Ymd_His');
    return "{$timestamp}_{$random}.{$extension}";
}

/**
 * Maps a file extension to a default category slug.
 */
function detectDefaultCategorySlug(string $extension): string
{
    return match (strtolower($extension)) {
        'pdf', 'docx', 'txt' => 'documents',
        'jpg', 'jpeg', 'png' => 'images',
        'zip'                => 'archives',
        default              => 'other',
    };
}

/**
 * Validates an uploaded file array item from $_FILES.
 * Returns ['extension' => string, 'mime' => string, 'size' => int] on success.
 */
function validateUploadedFile(array $file): array
{
    $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($errorCode !== UPLOAD_ERR_OK) {
        $message = match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File exceeds the maximum allowed upload size.',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            default => 'File upload failed with an unexpected error.',
        };
        throw new InvalidArgumentException($message);
    }

    $tmpPath = $file['tmp_name'] ?? '';
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new InvalidArgumentException('Invalid uploaded file source.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 && !file_exists($tmpPath)) {
        throw new InvalidArgumentException('Uploaded file is empty or missing.');
    }
    if ($size > MAX_FILE_SIZE) {
        throw new InvalidArgumentException('File exceeds maximum limit of ' . formatBytes(MAX_FILE_SIZE) . '.');
    }

    $originalName = (string) ($file['name'] ?? '');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowed = ALLOWED_EXTENSIONS;

    if ($extension === '' || !array_key_exists($extension, $allowed)) {
        throw new InvalidArgumentException(
            'Unsupported file type. Allowed: PDF, DOCX, TXT, JPG, JPEG, PNG, ZIP.'
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($tmpPath) ?: 'application/octet-stream';

    if (!in_array($detectedMime, $allowed[$extension], true)) {
        throw new InvalidArgumentException(
            "File content MIME type ({$detectedMime}) does not match .{$extension} extension."
        );
    }

    return [
        'extension' => $extension,
        'mime'      => $detectedMime,
        'size'      => $size,
    ];
}

/**
 * Formats a database file row for JSON API responses.
 */
function formatFileRecord(array $row): array
{
    $ext = strtolower((string) $row['file_extension']);
    $size = (int) $row['file_size'];

    return [
        'id'              => (int) $row['id'],
        'original_name'   => $row['original_name'],
        'stored_name'     => $row['stored_name'],
        'file_extension'  => strtoupper($ext),
        'extension_lower' => $ext,
        'mime_type'       => $row['mime_type'],
        'file_size'       => $size,
        'formatted_size'  => formatBytes($size),
        'category_id'        => $row['category_id'] !== null ? (int) $row['category_id'] : null,
        'category_name'      => $row['category_name'] ?? 'Uncategorized',
        'category_slug'      => $row['category_slug'] ?? 'other',
        'category_color'     => $row['category_color'] ?? '#64748b',
        'is_favorite'        => (bool) ($row['is_favorite'] ?? 0),
        'folder_id'          => isset($row['folder_id']) && $row['folder_id'] !== null ? (int) $row['folder_id'] : null,
        'folder_name'        => $row['folder_name'] ?? null,
        'is_deleted'         => (bool) ($row['is_deleted'] ?? 0),
        'deleted_at'         => $row['deleted_at'] ?? null,
        'original_folder_id' => isset($row['original_folder_id']) && $row['original_folder_id'] !== null ? (int) $row['original_folder_id'] : null,
        'is_previewable'     => in_array($ext, PREVIEWABLE_EXTENSIONS, true),
        'uploaded_at'        => $row['uploaded_at'],
        'updated_at'         => $row['updated_at'],
    ];
}
