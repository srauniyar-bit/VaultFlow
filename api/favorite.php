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
    if ($id <= 0) {
        jsonResponse(['success' => false, 'error' => 'Invalid file ID.'], 400);
    }

    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT id, is_favorite FROM files WHERE id = ? AND is_deleted = 0');
    $stmt->execute([$id]);
    $file = $stmt->fetch();

    if (!$file) {
        jsonResponse(['success' => false, 'error' => 'File not found.'], 404);
    }

    if (array_key_exists('is_favorite', $input)) {
        $newState = filter_var($input['is_favorite'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    } else {
        $newState = ((int) $file['is_favorite']) === 1 ? 0 : 1;
    }

    $update = $pdo->prepare('UPDATE files SET is_favorite = ? WHERE id = ?');
    $update->execute([$newState, $id]);

    jsonResponse([
        'success'     => true,
        'id'          => $id,
        'is_favorite' => (bool) $newState,
        'message'     => $newState ? 'Added to Favorites.' : 'Removed from Favorites.',
    ]);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'error'   => 'Failed to update favorite status: ' . $e->getMessage(),
    ], 500);
}
