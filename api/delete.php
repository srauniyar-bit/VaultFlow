<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

try {
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    verifyCsrfToken($input);

    $id = (int) ($input['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(['success' => false, 'error' => 'Invalid file ID.'], 400);
    }

    $pdo = getDbConnection();

    $stmt = $pdo->prepare('SELECT * FROM files WHERE id = ? AND is_deleted = 0');
    $stmt->execute([$id]);
    $file = $stmt->fetch();

    if (!$file) {
        jsonResponse(['success' => false, 'error' => 'File not found.'], 404);
    }

    // Soft-delete: move to Recycle Bin without removing physical file
    $deleteStmt = $pdo->prepare('
        UPDATE files
        SET is_deleted = 1, deleted_at = ?, original_folder_id = folder_id
        WHERE id = ? AND is_deleted = 0
    ');
    $deleteStmt->execute([date('Y-m-d H:i:s'), $id]);

    jsonResponse([
        'success' => true,
        'message' => 'File moved to Recycle Bin.',
    ]);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'error'   => 'Delete failed: ' . $e->getMessage(),
    ], 500);
}
