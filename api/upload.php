<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

try {
    verifyCsrfToken();
    ensureUploadDirectory();
    $pdo = getDbConnection();

    if (empty($_FILES['files'])) {
        jsonResponse(['success' => false, 'error' => 'Please select at least one file to upload.'], 400);
    }

    $requestedCategoryId = isset($_POST['category_id']) && $_POST['category_id'] !== ''
        ? (int) $_POST['category_id']
        : null;

    $requestedFolderId = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' && (int) $_POST['folder_id'] > 0
        ? (int) $_POST['folder_id']
        : null;

    $validFolderId = null;
    if ($requestedFolderId !== null) {
        $folderCheck = $pdo->prepare('SELECT id FROM folders WHERE id = ? AND is_deleted = 0');
        $folderCheck->execute([$requestedFolderId]);
        if ($folderCheck->fetchColumn() === false) {
            jsonResponse(['success' => false, 'error' => 'Target folder does not exist.'], 404);
        }
        $validFolderId = $requestedFolderId;
    }

    // Normalize single vs multiple file input structure
    $rawFiles = $_FILES['files'];
    $normalizedFiles = [];
    if (is_array($rawFiles['name'])) {
        $count = count($rawFiles['name']);
        for ($i = 0; $i < $count; $i++) {
            $normalizedFiles[] = [
                'name'     => $rawFiles['name'][$i],
                'type'     => $rawFiles['type'][$i],
                'tmp_name' => $rawFiles['tmp_name'][$i],
                'error'    => $rawFiles['error'][$i],
                'size'     => $rawFiles['size'][$i],
            ];
        }
    } else {
        $normalizedFiles[] = $rawFiles;
    }

    // Verify requested category exists if provided
    $validCategoryId = null;
    if ($requestedCategoryId !== null && $requestedCategoryId > 0) {
        $catCheck = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $catCheck->execute([$requestedCategoryId]);
        $foundCat = $catCheck->fetchColumn();
        if ($foundCat !== false) {
            $validCategoryId = (int) $foundCat;
        }
    }

    $uploaded = [];
    $errors = [];

    foreach ($normalizedFiles as $fileItem) {
        $rawName = (string) ($fileItem['name'] ?? 'file');
        try {
            $validated = validateUploadedFile($fileItem);
            $extension = $validated['extension'];
            $mime = $validated['mime'];
            $size = $validated['size'];

            // Prevent duplicate filenames from overwriting existing records or disk files
            $uniqueDisplayName = getUniqueDisplayName($pdo, $rawName, null, $validFolderId);
            $storedName = generateStoredFilename($extension);
            $destination = UPLOAD_DIR . DIRECTORY_SEPARATOR . $storedName;

            if (!move_uploaded_file($fileItem['tmp_name'], $destination)) {
                throw new RuntimeException("Failed to save '{$rawName}' to disk.");
            }

            // Determine category: user-selected or auto-detected by extension
            $categoryId = $validCategoryId;
            if ($categoryId === null) {
                $defaultSlug = detectDefaultCategorySlug($extension);
                $slugStmt = $pdo->prepare('SELECT id FROM categories WHERE slug = ? LIMIT 1');
                $slugStmt->execute([$defaultSlug]);
                $catId = $slugStmt->fetchColumn();
                $categoryId = $catId !== false ? (int) $catId : null;
            }

            $insertStmt = $pdo->prepare('
                INSERT INTO files (original_name, stored_name, file_extension, mime_type, file_size, category_id, folder_id)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ');
            $insertStmt->execute([
                $uniqueDisplayName,
                $storedName,
                $extension,
                $mime,
                $size,
                $categoryId,
                $validFolderId,
            ]);

            $newId = (int) $pdo->lastInsertId();
            $fetchStmt = $pdo->prepare('
                SELECT f.*, c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
                       fo.name AS folder_name
                FROM files f
                LEFT JOIN categories c ON c.id = f.category_id
                LEFT JOIN folders fo ON fo.id = f.folder_id
                WHERE f.id = ?
            ');
            $fetchStmt->execute([$newId]);
            $row = $fetchStmt->fetch();

            if ($row) {
                $uploaded[] = formatFileRecord($row);
            }
        } catch (Throwable $fileError) {
            $errors[] = [
                'file'  => $rawName,
                'error' => $fileError->getMessage(),
            ];
        }
    }

    if (empty($uploaded) && !empty($errors)) {
        jsonResponse([
            'success' => false,
            'error'   => $errors[0]['error'],
            'errors'  => $errors,
        ], 400);
    }

    jsonResponse([
        'success'  => true,
        'uploaded' => $uploaded,
        'errors'   => $errors,
        'message'  => count($uploaded) . ' file(s) uploaded successfully.',
    ], 201);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'error'   => 'Upload error: ' . $e->getMessage(),
    ], 500);
}
