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

    $ext = strtolower((string) $file['file_extension']);
    if (!in_array($ext, PREVIEWABLE_EXTENSIONS, true)) {
        http_response_code(415);
        exit('Preview is not supported for this file type.');
    }

    $uploadRoot = realpath(UPLOAD_DIR);
    $filePath = realpath(UPLOAD_DIR . DIRECTORY_SEPARATOR . basename((string) $file['stored_name']));

    if ($uploadRoot === false || $filePath === false || strpos($filePath, $uploadRoot) !== 0 || !is_file($filePath)) {
        http_response_code(404);
        exit('File missing on disk.');
    }

    $mimeMap = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'txt'  => 'text/plain; charset=utf-8',
    ];

    $contentType = $mimeMap[$ext] ?? $file['mime_type'];
    $safeName = sanitizeFilename((string) $file['original_name']);

    header('Content-Type: ' . $contentType);
    header("Content-Disposition: inline; filename=\"{$safeName}\"");
    header('Content-Length: ' . filesize($filePath));
    header('X-Content-Type-Options: nosniff');

    readfile($filePath);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    exit('Preview failed.');
}
