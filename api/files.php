<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

try {
    $pdo = getDbConnection();

    $search = trim((string) ($_GET['search'] ?? ''));
    $type = strtolower(trim((string) ($_GET['type'] ?? '')));
    $category = trim((string) ($_GET['category'] ?? ''));
    $favorites = trim((string) ($_GET['favorites'] ?? ''));
    $folderIdParam = trim((string) ($_GET['folder_id'] ?? ''));
    $sortBy = strtolower(trim((string) ($_GET['sort_by'] ?? 'date')));
    $sortDir = strtoupper(trim((string) ($_GET['sort_dir'] ?? 'DESC')));

    $allowedSortColumns = [
        'name' => 'f.original_name',
        'date' => 'f.uploaded_at',
        'size' => 'f.file_size',
    ];
    $orderColumn = $allowedSortColumns[$sortBy] ?? 'f.uploaded_at';
    $orderDirection = $sortDir === 'ASC' ? 'ASC' : 'DESC';

    $where = ['f.is_deleted = 0'];
    $params = [];

    if ($search !== '') {
        $where[] = 'f.original_name LIKE :search';
        $params[':search'] = '%' . $search . '%';
    }

    if ($type !== '' && $type !== 'all') {
        $where[] = 'f.file_extension = :type';
        $params[':type'] = $type;
    }

    if ($category !== '' && $category !== 'all') {
        if (ctype_digit($category)) {
            $where[] = 'f.category_id = :category_id';
            $params[':category_id'] = (int) $category;
        } else {
            $where[] = 'c.slug = :category_slug';
            $params[':category_slug'] = $category;
        }
    }

    if ($favorites === '1' || $favorites === 'true') {
        $where[] = 'f.is_favorite = 1';
    }

    if ($folderIdParam !== '' && $folderIdParam !== 'all') {
        if ($folderIdParam === 'root' || $folderIdParam === '0') {
            $where[] = 'f.folder_id IS NULL';
        } elseif (ctype_digit($folderIdParam)) {
            $where[] = 'f.folder_id = :folder_id';
            $params[':folder_id'] = (int) $folderIdParam;
        }
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $sql = "
        SELECT f.*, c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
               fo.name AS folder_name
        FROM files f
        LEFT JOIN categories c ON c.id = f.category_id
        LEFT JOIN folders fo ON fo.id = f.folder_id
        {$whereSql}
        ORDER BY {$orderColumn} {$orderDirection}, f.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $files = array_map('formatFileRecord', $rows);

    jsonResponse([
        'success' => true,
        'count'   => count($files),
        'data'    => $files,
    ]);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'error'   => 'Failed to fetch files: ' . $e->getMessage(),
    ], 500);
}
