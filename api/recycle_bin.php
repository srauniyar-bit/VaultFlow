<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Safely deletes a physical file from UPLOAD_DIR.
 */
function unlinkStoredFile(string $storedName): void
{
    $uploadRoot = realpath(UPLOAD_DIR);
    $filePath = realpath(UPLOAD_DIR . DIRECTORY_SEPARATOR . basename($storedName));
    if ($uploadRoot !== false && $filePath !== false && strpos($filePath, $uploadRoot) === 0 && is_file($filePath)) {
        @unlink($filePath);
    }
}

try {
    $pdo = getDbConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $search = trim((string) ($_GET['search'] ?? ''));
        $params = [];
        $fileWhere = 'f.is_deleted = 1';
        $folderWhere = 'fo.is_deleted = 1';

        if ($search !== '') {
            $fileWhere .= ' AND f.original_name LIKE ?';
            $folderWhere .= ' AND fo.name LIKE ?';
            $params[] = '%' . $search . '%';
        }

        $fileStmt = $pdo->prepare("
            SELECT f.*, c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
                   fo.name AS folder_name
            FROM files f
            LEFT JOIN categories c ON c.id = f.category_id
            LEFT JOIN folders fo ON fo.id = f.original_folder_id
            WHERE {$fileWhere}
            ORDER BY f.deleted_at DESC, f.id DESC
        ");
        $fileStmt->execute($params);
        $deletedFiles = array_map('formatFileRecord', $fileStmt->fetchAll());

        $folderStmt = $pdo->prepare("
            SELECT fo.id, fo.name, fo.parent_id, fo.original_parent_id, fo.deleted_at,
                   (SELECT COUNT(*) FROM files f WHERE f.folder_id = fo.id AND f.is_deleted = 1) AS file_count
            FROM folders fo
            WHERE {$folderWhere}
            ORDER BY fo.deleted_at DESC, fo.id DESC
        ");
        $folderStmt->execute($params);
        $deletedFolders = $folderStmt->fetchAll();

        foreach ($deletedFolders as &$df) {
            $df['id'] = (int) $df['id'];
            $df['file_count'] = (int) $df['file_count'];
        }
        unset($df);

        jsonResponse([
            'success' => true,
            'files'   => $deletedFiles,
            'folders' => $deletedFolders,
            'count'   => count($deletedFiles) + count($deletedFolders),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
    }

    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    verifyCsrfToken($input);

    $action = strtolower(trim((string) ($input['action'] ?? '')));
    $id = (int) ($input['id'] ?? 0);

    if ($action === 'restore_file') {
        if ($id <= 0) {
            jsonResponse(['success' => false, 'error' => 'Invalid file ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT * FROM files WHERE id = ? AND is_deleted = 1');
        $stmt->execute([$id]);
        $file = $stmt->fetch();
        if (!$file) {
            jsonResponse(['success' => false, 'error' => 'Deleted file not found.'], 404);
        }

        $targetFolderId = null;
        if ($file['original_folder_id'] !== null) {
            $origFolderId = (int) $file['original_folder_id'];
            $fCheck = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
            $fCheck->execute([$origFolderId]);
            if ($fCheck->fetchColumn() !== false) {
                $targetFolderId = $origFolderId;
            }
        }

        $restoredName = getUniqueDisplayName($pdo, (string) $file['original_name'], $id, $targetFolderId);

        $upd = $pdo->prepare('
            UPDATE files
            SET is_deleted = 0, deleted_at = NULL, folder_id = ?, original_folder_id = NULL, original_name = ?
            WHERE id = ?
        ');
        $upd->execute([$targetFolderId, $restoredName, $id]);

        jsonResponse([
            'success' => true,
            'message' => $targetFolderId !== null
                ? "Restored '{$restoredName}' to its original folder."
                : "Restored '{$restoredName}' to Home.",
        ]);
    }

    if ($action === 'restore_folder') {
        if ($id <= 0) {
            jsonResponse(['success' => false, 'error' => 'Invalid folder ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT * FROM folders WHERE id = ? AND is_deleted = 1');
        $stmt->execute([$id]);
        $folder = $stmt->fetch();
        if (!$folder) {
            jsonResponse(['success' => false, 'error' => 'Deleted folder not found.'], 404);
        }

        $pdo->beginTransaction();
        try {
            $targetParentId = null;
            if ($folder['original_parent_id'] !== null) {
                $origParent = (int) $folder['original_parent_id'];
                $pCheck = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
                $pCheck->execute([$origParent]);
                if ($pCheck->fetchColumn() !== false) {
                    $targetParentId = $origParent;
                }
            }

            $descendants = getDescendantFolderIds($pdo, $id, 1);
            $allFolderIds = array_merge([$id], $descendants);
            $placeholders = implode(',', array_fill(0, count($allFolderIds), '?'));

            // Restore root folder to targetParentId (if active) or root
            $rootUpd = $pdo->prepare('
                UPDATE folders
                SET is_deleted = 0, deleted_at = NULL, parent_id = ?, original_parent_id = NULL
                WHERE id = ?
            ');
            $rootUpd->execute([$targetParentId, $id]);

            if (!empty($descendants)) {
                $descPlaceholders = implode(',', array_fill(0, count($descendants), '?'));
                $descUpd = $pdo->prepare("
                    UPDATE folders
                    SET is_deleted = 0, deleted_at = NULL, original_parent_id = NULL
                    WHERE id IN ({$descPlaceholders})
                ");
                $descUpd->execute($descendants);
            }

            // Restore files belonging to this folder subtree
            $fileUpd = $pdo->prepare("
                UPDATE files
                SET is_deleted = 0, deleted_at = NULL, original_folder_id = NULL
                WHERE folder_id IN ({$placeholders}) AND is_deleted = 1
            ");
            $fileUpd->execute($allFolderIds);

            $pdo->commit();
        } catch (Throwable $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }

        jsonResponse(['success' => true, 'message' => "Folder '{$folder['name']}' restored."]);
    }

    if ($action === 'permanent_delete_file') {
        if ($id <= 0) {
            jsonResponse(['success' => false, 'error' => 'Invalid file ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT id, stored_name FROM files WHERE id = ? AND is_deleted = 1');
        $stmt->execute([$id]);
        $file = $stmt->fetch();
        if (!$file) {
            jsonResponse(['success' => false, 'error' => 'Deleted file not found.'], 404);
        }

        $del = $pdo->prepare('DELETE FROM files WHERE id = ? AND is_deleted = 1');
        $del->execute([$id]);
        unlinkStoredFile((string) $file['stored_name']);

        jsonResponse(['success' => true, 'message' => 'File permanently deleted.']);
    }

    if ($action === 'permanent_delete_folder') {
        if ($id <= 0) {
            jsonResponse(['success' => false, 'error' => 'Invalid folder ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 1');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            jsonResponse(['success' => false, 'error' => 'Deleted folder not found.'], 404);
        }

        $storedNames = [];
        $pdo->beginTransaction();
        try {
            $descendants = getDescendantFolderIds($pdo, $id, 1);
            $allFolderIds = array_merge([$id], $descendants);
            $placeholders = implode(',', array_fill(0, count($allFolderIds), '?'));

            $fStmt = $pdo->prepare("SELECT stored_name FROM files WHERE folder_id IN ({$placeholders}) AND is_deleted = 1");
            $fStmt->execute($allFolderIds);
            $storedNames = $fStmt->fetchAll(PDO::FETCH_COLUMN);

            $delFiles = $pdo->prepare("DELETE FROM files WHERE folder_id IN ({$placeholders}) AND is_deleted = 1");
            $delFiles->execute($allFolderIds);

            $delFolder = $pdo->prepare('DELETE FROM folders WHERE id = ?');
            $delFolder->execute([$id]);

            $pdo->commit();
        } catch (Throwable $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }

        foreach ($storedNames as $sn) {
            unlinkStoredFile((string) $sn);
        }

        jsonResponse(['success' => true, 'message' => 'Folder permanently deleted.']);
    }

    if ($action === 'empty') {
        $storedNames = [];
        $pdo->beginTransaction();
        try {
            $storedNames = $pdo->query('SELECT stored_name FROM files WHERE is_deleted = 1')->fetchAll(PDO::FETCH_COLUMN);
            $pdo->exec('DELETE FROM files WHERE is_deleted = 1');
            $pdo->exec('DELETE FROM folders WHERE is_deleted = 1');
            $pdo->commit();
        } catch (Throwable $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }

        foreach ($storedNames as $sn) {
            unlinkStoredFile((string) $sn);
        }

        jsonResponse(['success' => true, 'message' => 'Recycle Bin emptied.']);
    }

    jsonResponse(['success' => false, 'error' => 'Unsupported Recycle Bin action.'], 400);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Recycle Bin error: ' . $e->getMessage()], 500);
}
