<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Builds breadcrumb trail from root down to the given folder ID.
 */
function buildFolderBreadcrumbs(PDO $pdo, ?int $folderId): array
{
    $trail = [];
    $current = $folderId;
    $guard = 0;

    while ($current !== null && $guard < 50) {
        $stmt = $pdo->prepare('SELECT id, name, parent_id FROM folders WHERE id = ? AND is_deleted = 0');
        $stmt->execute([$current]);
        $row = $stmt->fetch();
        if (!$row) {
            break;
        }
        $trail[] = [
            'id'   => (int) $row['id'],
            'name' => $row['name'],
        ];
        $current = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
        $guard++;
    }

    $trail[] = ['id' => null, 'name' => 'Home'];
    return array_reverse($trail);
}

/**
 * Checks if a sibling folder with the same name already exists under parent_id.
 */
function folderSiblingExists(PDO $pdo, string $name, ?int $parentId, ?int $excludeId = null): bool
{
    $sql = 'SELECT COUNT(*) FROM folders WHERE name = ? AND is_deleted = 0';
    $params = [$name];

    if ($parentId === null) {
        $sql .= ' AND parent_id IS NULL';
    } else {
        $sql .= ' AND parent_id = ?';
        $params[] = $parentId;
    }

    if ($excludeId !== null) {
        $sql .= ' AND id != ?';
        $params[] = $excludeId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn() > 0;
}

try {
    $pdo = getDbConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $parentParam = trim((string) ($_GET['parent_id'] ?? ''));
        $parentId = ($parentParam === '' || $parentParam === '0' || $parentParam === 'root')
            ? null
            : (ctype_digit($parentParam) ? (int) $parentParam : null);

        if ($parentId !== null) {
            $check = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
            $check->execute([$parentId]);
            if ($check->fetchColumn() === false) {
                jsonResponse(['success' => false, 'error' => 'Folder not found.'], 404);
            }
        }

        // Direct child folders with item counts
        $sql = '
            SELECT fo.id, fo.name, fo.parent_id, fo.created_at, fo.updated_at,
                   (SELECT COUNT(*) FROM folders c WHERE c.parent_id = fo.id AND c.is_deleted = 0) AS subfolder_count,
                   (SELECT COUNT(*) FROM files f WHERE f.folder_id = fo.id AND f.is_deleted = 0) AS file_count
            FROM folders fo
            WHERE fo.is_deleted = 0 AND ' . ($parentId === null ? 'fo.parent_id IS NULL' : 'fo.parent_id = ?') . '
            ORDER BY fo.name ASC
        ';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($parentId === null ? [] : [$parentId]);
        $folders = $stmt->fetchAll();

        foreach ($folders as &$f) {
            $f['id'] = (int) $f['id'];
            $f['parent_id'] = $f['parent_id'] !== null ? (int) $f['parent_id'] : null;
            $f['subfolder_count'] = (int) $f['subfolder_count'];
            $f['file_count'] = (int) $f['file_count'];
            $f['item_count'] = $f['subfolder_count'] + $f['file_count'];
        }
        unset($f);

        // Flat list of all active folders for "Move to Folder" selectors
        $allFolders = $pdo->query('
            SELECT id, name, parent_id
            FROM folders
            WHERE is_deleted = 0
            ORDER BY name ASC
        ')->fetchAll();

        foreach ($allFolders as &$af) {
            $af['id'] = (int) $af['id'];
            $af['parent_id'] = $af['parent_id'] !== null ? (int) $af['parent_id'] : null;
        }
        unset($af);

        jsonResponse([
            'success'     => true,
            'parent_id'   => $parentId,
            'breadcrumbs' => buildFolderBreadcrumbs($pdo, $parentId),
            'data'        => $folders,
            'all_folders' => $allFolders,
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

    if ($action === 'create') {
        $name = sanitizeFolderName((string) ($input['name'] ?? ''));
        $parentId = isset($input['parent_id']) && $input['parent_id'] !== '' && (int) $input['parent_id'] > 0
            ? (int) $input['parent_id']
            : null;

        if ($parentId !== null) {
            $pCheck = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
            $pCheck->execute([$parentId]);
            if ($pCheck->fetchColumn() === false) {
                jsonResponse(['success' => false, 'error' => 'Parent folder does not exist.'], 404);
            }
        }

        if (folderSiblingExists($pdo, $name, $parentId)) {
            jsonResponse(['success' => false, 'error' => "A folder named '{$name}' already exists here."], 409);
        }

        $stmt = $pdo->prepare('INSERT INTO folders (name, parent_id) VALUES (?, ?)');
        $stmt->execute([$name, $parentId]);
        $newId = (int) $pdo->lastInsertId();

        jsonResponse([
            'success' => true,
            'message' => "Folder '{$name}' created.",
            'data'    => ['id' => $newId, 'name' => $name, 'parent_id' => $parentId],
        ], 201);
    }

    if ($action === 'rename') {
        $id = (int) ($input['id'] ?? 0);
        $name = sanitizeFolderName((string) ($input['name'] ?? ''));
        if ($id <= 0) {
            jsonResponse(['success' => false, 'error' => 'Invalid folder ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT id, parent_id FROM folders WHERE id = ? AND is_deleted = 0');
        $stmt->execute([$id]);
        $folder = $stmt->fetch();
        if (!$folder) {
            jsonResponse(['success' => false, 'error' => 'Folder not found.'], 404);
        }

        $parentId = $folder['parent_id'] !== null ? (int) $folder['parent_id'] : null;
        if (folderSiblingExists($pdo, $name, $parentId, $id)) {
            jsonResponse(['success' => false, 'error' => "A folder named '{$name}' already exists here."], 409);
        }

        $upd = $pdo->prepare('UPDATE folders SET name = ? WHERE id = ?');
        $upd->execute([$name, $id]);

        jsonResponse(['success' => true, 'message' => 'Folder renamed successfully.']);
    }

    if ($action === 'move') {
        $id = (int) ($input['id'] ?? 0);
        $targetParentId = isset($input['target_parent_id']) && $input['target_parent_id'] !== '' && (int) $input['target_parent_id'] > 0
            ? (int) $input['target_parent_id']
            : null;

        if ($id <= 0) {
            jsonResponse(['success' => false, 'error' => 'Invalid folder ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT id, name, parent_id FROM folders WHERE id = ? AND is_deleted = 0');
        $stmt->execute([$id]);
        $folder = $stmt->fetch();
        if (!$folder) {
            jsonResponse(['success' => false, 'error' => 'Folder not found.'], 404);
        }

        if ($targetParentId === $id) {
            jsonResponse(['success' => false, 'error' => 'Cannot move a folder into itself.'], 400);
        }

        if ($targetParentId !== null) {
            $tCheck = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
            $tCheck->execute([$targetParentId]);
            if ($tCheck->fetchColumn() === false) {
                jsonResponse(['success' => false, 'error' => 'Target parent folder not found.'], 404);
            }

            $descendants = getDescendantFolderIds($pdo, $id, 0);
            if (in_array($targetParentId, $descendants, true)) {
                jsonResponse(['success' => false, 'error' => 'Cannot move a folder into one of its subfolders.'], 400);
            }
        }

        if (folderSiblingExists($pdo, $folder['name'], $targetParentId, $id)) {
            jsonResponse(['success' => false, 'error' => "A folder named '{$folder['name']}' already exists in the destination."], 409);
        }

        $upd = $pdo->prepare('UPDATE folders SET parent_id = ? WHERE id = ?');
        $upd->execute([$targetParentId, $id]);

        jsonResponse(['success' => true, 'message' => 'Folder moved successfully.']);
    }

    if ($action === 'delete') {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'error' => 'Invalid folder ID.'], 400);
        }

        $stmt = $pdo->prepare('SELECT id, name, parent_id FROM folders WHERE id = ? AND is_deleted = 0');
        $stmt->execute([$id]);
        $folder = $stmt->fetch();
        if (!$folder) {
            jsonResponse(['success' => false, 'error' => 'Folder not found.'], 404);
        }

        $pdo->beginTransaction();
        try {
            $descendants = getDescendantFolderIds($pdo, $id, 0);
            $allFolderIds = array_merge([$id], $descendants);
            $placeholders = implode(',', array_fill(0, count($allFolderIds), '?'));
            $now = date('Y-m-d H:i:s');

            // Preserve original_parent_id on the root deleted folder; keep parent_id intact for structure
            $rootFolderStmt = $pdo->prepare('
                UPDATE folders
                SET is_deleted = 1, deleted_at = ?, original_parent_id = parent_id
                WHERE id = ? AND is_deleted = 0
            ');
            $rootFolderStmt->execute([$now, $id]);

            if (!empty($descendants)) {
                $descPlaceholders = implode(',', array_fill(0, count($descendants), '?'));
                $descStmt = $pdo->prepare("
                    UPDATE folders
                    SET is_deleted = 1, deleted_at = ?, original_parent_id = parent_id
                    WHERE id IN ({$descPlaceholders}) AND is_deleted = 0
                ");
                $descStmt->execute(array_merge([$now], $descendants));
            }

            // Soft-delete all active files inside this folder subtree
            $fileStmt = $pdo->prepare("
                UPDATE files
                SET is_deleted = 1, deleted_at = ?, original_folder_id = folder_id
                WHERE folder_id IN ({$placeholders}) AND is_deleted = 0
            ");
            $fileStmt->execute(array_merge([$now], $allFolderIds));

            $pdo->commit();
        } catch (Throwable $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }

        jsonResponse([
            'success' => true,
            'message' => "Folder '{$folder['name']}' and its contents moved to Recycle Bin.",
        ]);
    }

    jsonResponse(['success' => false, 'error' => 'Unsupported folder action.'], 400);
} catch (InvalidArgumentException $e) {
    jsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Folder operation failed: ' . $e->getMessage()], 500);
}
