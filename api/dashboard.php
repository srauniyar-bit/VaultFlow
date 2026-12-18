<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

try {
    $pdo = getDbConnection();

    // Total active files and total storage
    $summary = $pdo->query('
        SELECT COUNT(*) AS total_files,
               COALESCE(SUM(file_size), 0) AS total_storage,
               COALESCE(SUM(CASE WHEN is_favorite = 1 THEN 1 ELSE 0 END), 0) AS favorites_count
        FROM files
        WHERE is_deleted = 0
    ')->fetch();

    $totalFiles = (int) ($summary['total_files'] ?? 0);
    $totalStorage = (int) ($summary['total_storage'] ?? 0);
    $favoritesCount = (int) ($summary['favorites_count'] ?? 0);

    $foldersCount = (int) $pdo->query('SELECT COUNT(*) FROM folders WHERE is_deleted = 0')->fetchColumn();
    $recycleBinFiles = (int) $pdo->query('SELECT COUNT(*) FROM files WHERE is_deleted = 1')->fetchColumn();
    $recycleBinFolders = (int) $pdo->query('SELECT COUNT(*) FROM folders WHERE is_deleted = 1')->fetchColumn();
    $recycleBinCount = $recycleBinFiles + $recycleBinFolders;

    // Categories breakdown (active files only)
    $categories = $pdo->query('
        SELECT c.id, c.name, c.slug, c.color,
               COUNT(f.id) AS file_count,
               COALESCE(SUM(f.file_size), 0) AS storage_used
        FROM categories c
        LEFT JOIN files f ON f.category_id = c.id AND f.is_deleted = 0
        GROUP BY c.id, c.name, c.slug, c.color
        ORDER BY c.id ASC
    ')->fetchAll();

    foreach ($categories as &$cat) {
        $cat['id'] = (int) $cat['id'];
        $cat['file_count'] = (int) $cat['file_count'];
        $cat['storage_used'] = (int) $cat['storage_used'];
        $cat['formatted_storage'] = formatBytes($cat['storage_used']);
    }
    unset($cat);

    // Recently uploaded active files (latest 5)
    $recentRows = $pdo->query('
        SELECT f.*, c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
               fo.name AS folder_name
        FROM files f
        LEFT JOIN categories c ON c.id = f.category_id
        LEFT JOIN folders fo ON fo.id = f.folder_id
        WHERE f.is_deleted = 0
        ORDER BY f.uploaded_at DESC, f.id DESC
        LIMIT 5
    ')->fetchAll();

    $recentFiles = array_map('formatFileRecord', $recentRows);

    // File type breakdown
    $typeBreakdown = $pdo->query('
        SELECT UPPER(file_extension) AS file_type, COUNT(*) AS count, COALESCE(SUM(file_size), 0) AS size
        FROM files
        WHERE is_deleted = 0
        GROUP BY file_extension
        ORDER BY count DESC
    ')->fetchAll();

    jsonResponse([
        'success' => true,
        'data' => [
            'total_files'       => $totalFiles,
            'favorites_count'   => $favoritesCount,
            'folders_count'     => $foldersCount,
            'recycle_bin_count' => $recycleBinCount,
            'total_storage'     => $totalStorage,
            'formatted_storage' => formatBytes($totalStorage),
            'storage_quota'     => STORAGE_QUOTA_BYTES,
            'formatted_quota'   => formatBytes(STORAGE_QUOTA_BYTES),
            'storage_percent'   => STORAGE_QUOTA_BYTES > 0
                ? min(100, round(($totalStorage / STORAGE_QUOTA_BYTES) * 100, 1))
                : 0,
            'categories'        => $categories,
            'recent_files'      => $recentFiles,
            'type_breakdown'    => $typeBreakdown,
        ],
    ]);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'error'   => 'Database connection or query failed: ' . $e->getMessage(),
    ], 500);
}
