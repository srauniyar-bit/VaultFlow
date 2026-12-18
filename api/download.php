<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

try {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        exit('Invalid file ID.');
    }

    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM files WHERE id = ? AND is_deleted = 0');
    $stmt->execute([$id]);
    $file = $stmt->fetch();

    if (!$file) {
        http_response_code(404);
        exit('File not found.');
    }

    $uploadRoot = realpath(UPLOAD_DIR);
    $filePath = realpath(UPLOAD_DIR . DIRECTORY_SEPARATOR . basename((string) $file['stored_name']));

    if ($uploadRoot === false || $filePath === false || strpos($filePath, $uploadRoot) !== 0 || !is_file($filePath)) {
        http_response_code(404);
        exit('File missing on disk.');
    }

    $downloadName = sanitizeFilename((string) $file['original_name']);
    $encodedName = rawurlencode($downloadName);

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $file['mime_type']);
    header("Content-Disposition: attachment; filename=\"{$downloadName}\"; filename*=UTF-8''{$encodedName}");
    header('Content-Length: ' . filesize($filePath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');

    readfile($filePath);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    exit('Download failed.');
}
