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

    $action = strtolower(trim((string) ($input['action'] ?? '')));
    $rawIds = $input['ids'] ?? [];
    if (is_string($rawIds)) {
        $rawIds = json_decode($rawIds, true) ?? [];
    }

    $fileIds = array_values(array_unique(array_filter(array_map('intval', (array) $rawIds), fn(int $v) => $v > 0)));

    if (empty($fileIds)) {
        jsonResponse(['success' => false, 'error' => 'No valid files selected.'], 400);
    }

    $pdo = getDbConnection();
    $placeholders = implode(',', array_fill(0, count($fileIds), '?'));

    // Fetch only active (non-deleted) files matching requested IDs
    $stmt = $pdo->prepare("SELECT * FROM files WHERE id IN ({$placeholders}) AND is_deleted = 0");
    $stmt->execute($fileIds);
    $files = $stmt->fetchAll();

    if (empty($files)) {
        jsonResponse(['success' => false, 'error' => 'No active files found for selection.'], 404);
    }

    $validIds = array_map(fn(array $f) => (int) $f['id'], $files);
    $validPlaceholders = implode(',', array_fill(0, count($validIds), '?'));

    if ($action === 'favorite' || $action === 'unfavorite') {
        $favVal = $action === 'favorite' ? 1 : 0;
        $upd = $pdo->prepare("UPDATE files SET is_favorite = ? WHERE id IN ({$validPlaceholders})");
        $upd->execute(array_merge([$favVal], $validIds));

        jsonResponse([
            'success' => true,
            'message' => $favVal
                ? count($validIds) . ' file(s) added to Favorites.'
                : count($validIds) . ' file(s) removed from Favorites.',
        ]);
    }

    if ($action === 'delete') {
        $now = date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare("
                UPDATE files
                SET is_deleted = 1, deleted_at = ?, original_folder_id = folder_id
                WHERE id IN ({$validPlaceholders}) AND is_deleted = 0
            ");
            $del->execute(array_merge([$now], $validIds));
            $pdo->commit();
        } catch (Throwable $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }

        jsonResponse([
            'success' => true,
            'message' => count($validIds) . ' file(s) moved to Recycle Bin.',
        ]);
    }

    if ($action === 'move') {
        $targetFolderId = isset($input['folder_id']) && $input['folder_id'] !== '' && (int) $input['folder_id'] > 0
            ? (int) $input['folder_id']
            : null;

        if ($targetFolderId !== null) {
            $fCheck = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
            $fCheck->execute([$targetFolderId]);
            if ($fCheck->fetchColumn() === false) {
                jsonResponse(['success' => false, 'error' => 'Destination folder not found.'], 404);
            }
        }

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare('UPDATE files SET folder_id = ?, original_name = ? WHERE id = ?');
            foreach ($files as $file) {
                $fid = (int) $file['id'];
                $uniqueName = getUniqueDisplayName($pdo, (string) $file['original_name'], $fid, $targetFolderId);
                $upd->execute([$targetFolderId, $uniqueName, $fid]);
            }
            $pdo->commit();
        } catch (Throwable $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }

        jsonResponse([
            'success' => true,
            'message' => count($validIds) . ' file(s) moved successfully.',
        ]);
    }

    if ($action === 'download') {
        if (!class_exists('ZipArchive')) {
            jsonResponse(['success' => false, 'error' => 'PHP ZipArchive extension is not enabled.'], 500);
        }

        $uploadRoot = realpath(UPLOAD_DIR);
        if ($uploadRoot === false) {
            jsonResponse(['success' => false, 'error' => 'Uploads directory not found.'], 500);
        }

        $tempZip = tempnam(sys_get_temp_dir(), 'vaultflow_');
        if ($tempZip === false) {
            jsonResponse(['success' => false, 'error' => 'Unable to create temporary ZIP file.'], 500);
        }

        $zip = new ZipArchive();
        if ($zip->open($tempZip, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tempZip);
            jsonResponse(['success' => false, 'error' => 'Unable to initialize ZIP archive.'], 500);
        }

        $addedCount = 0;
        $usedNames = [];

        foreach ($files as $file) {
            $filePath = realpath(UPLOAD_DIR . DIRECTORY_SEPARATOR . basename((string) $file['stored_name']));
            if ($filePath === false || strpos($filePath, $uploadRoot) !== 0 || !is_file($filePath)) {
                continue;
            }

            $entryName = sanitizeFilename((string) $file['original_name']);
            if (isset($usedNames[$entryName])) {
                $ext = pathinfo($entryName, PATHINFO_EXTENSION);
                $base = pathinfo($entryName, PATHINFO_FILENAME);
                $idx = $usedNames[$entryName]++;
                $entryName = $ext !== '' ? "{$base} ({$idx}).{$ext}" : "{$base} ({$idx})";
            } else {
                $usedNames[$entryName] = 1;
            }

            $zip->addFile($filePath, $entryName);
            $addedCount++;
        }

        $zip->close();

        if ($addedCount === 0 || !is_file($tempZip)) {
            @unlink($tempZip);
            jsonResponse(['success' => false, 'error' => 'None of the selected files were available on disk.'], 404);
        }

        $downloadName = 'vaultflow_files_' . date('Ymd_His') . '.zip';
        header('Content-Description: File Transfer');
        header('Content-Type: application/zip');
        header("Content-Disposition: attachment; filename=\"{$downloadName}\"");
        header('Content-Length: ' . filesize($tempZip));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, must-revalidate');

        readfile($tempZip);
        @unlink($tempZip);
        exit;
    }

    jsonResponse(['success' => false, 'error' => 'Unsupported bulk action.'], 400);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Bulk action failed: ' . $e->getMessage()], 500);
}
