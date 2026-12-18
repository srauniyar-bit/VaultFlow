<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

try {
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    verifyCsrfToken($input);

    $id = (int) ($input['id'] ?? 0);
    $newNameRaw = trim((string) ($input['new_name'] ?? ''));
    $categoryId = array_key_exists('category_id', $input) && $input['category_id'] !== ''
        ? (int) $input['category_id']
        : null;
    $hasFolderParam = array_key_exists('folder_id', $input);

    if ($id <= 0) {
        jsonResponse(['success' => false, 'error' => 'Invalid file ID.'], 400);
    }
    if ($newNameRaw === '') {
        jsonResponse(['success' => false, 'error' => 'Filename cannot be empty.'], 400);
    }

    $pdo = getDbConnection();

    $stmt = $pdo->prepare('SELECT * FROM files WHERE id = ? AND is_deleted = 0');
    $stmt->execute([$id]);
    $file = $stmt->fetch();

    if (!$file) {
        jsonResponse(['success' => false, 'error' => 'File not found.'], 404);
    }

    $targetFolderId = $file['folder_id'] !== null ? (int) $file['folder_id'] : null;
    if ($hasFolderParam) {
        $rawFolderId = $input['folder_id'];
        if ($rawFolderId === null || $rawFolderId === '' || (int) $rawFolderId === 0) {
            $targetFolderId = null;
        } else {
            $candidateFolderId = (int) $rawFolderId;
            $fCheck = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
            $fCheck->execute([$candidateFolderId]);
            if ($fCheck->fetchColumn() === false) {
                jsonResponse(['success' => false, 'error' => 'Target folder not found.'], 404);
            }
            $targetFolderId = $candidateFolderId;
        }
    }

    $originalExt = strtolower((string) $file['file_extension']);
    $sanitized = sanitizeFilename($newNameRaw);

    // Keep the original file extension intact so file type/MIME stays consistent
    $baseName = pathinfo($sanitized, PATHINFO_FILENAME);
    if ($baseName === '') {
        $baseName = 'untitled';
    }
    $desiredName = "{$baseName}.{$originalExt}";

    // Ensure no duplicate display name collides in the target folder
    $uniqueName = getUniqueDisplayName($pdo, $desiredName, $id, $targetFolderId);

    // Validate category if passed
    $targetCategoryId = $file['category_id'] !== null ? (int) $file['category_id'] : null;
    if ($categoryId !== null) {
        if ($categoryId === 0) {
            $targetCategoryId = null;
        } else {
            $catStmt = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
            $catStmt->execute([$categoryId]);
            if ($catStmt->fetchColumn() !== false) {
                $targetCategoryId = $categoryId;
            }
        }
    }

    $update = $pdo->prepare('UPDATE files SET original_name = ?, category_id = ?, folder_id = ? WHERE id = ?');
    $update->execute([$uniqueName, $targetCategoryId, $targetFolderId, $id]);

    $fetch = $pdo->prepare('
        SELECT f.*, c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
               fo.name AS folder_name
        FROM files f
        LEFT JOIN categories c ON c.id = f.category_id
        LEFT JOIN folders fo ON fo.id = f.folder_id
        WHERE f.id = ?
    ');
    $fetch->execute([$id]);
    $updatedRow = $fetch->fetch();

    jsonResponse([
        'success' => true,
        'message' => 'File updated successfully.',
        'data'    => formatFileRecord($updatedRow),
    ]);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'error'   => 'Rename failed: ' . $e->getMessage(),
    ], 500);
}
