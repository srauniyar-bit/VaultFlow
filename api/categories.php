<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

try {
    $pdo = getDbConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $rows = $pdo->query('
            SELECT c.id, c.name, c.slug, c.color,
                   COUNT(f.id) AS file_count,
                   COALESCE(SUM(f.file_size), 0) AS storage_used
            FROM categories c
            LEFT JOIN files f ON f.category_id = c.id AND f.is_deleted = 0
            GROUP BY c.id, c.name, c.slug, c.color
            ORDER BY c.id ASC
        ')->fetchAll();

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['file_count'] = (int) $row['file_count'];
            $row['storage_used'] = (int) $row['storage_used'];
            $row['formatted_storage'] = formatBytes($row['storage_used']);
        }
        unset($row);

        jsonResponse(['success' => true, 'data' => $rows]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        verifyCsrfToken($input);

        $name = trim((string) ($input['name'] ?? ''));
        $color = trim((string) ($input['color'] ?? '#6366f1'));

        if ($name === '' || mb_strlen($name) > 80) {
            jsonResponse(['success' => false, 'error' => 'Category name must be 1-80 characters.'], 400);
        }

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $color = '#6366f1';
        }

        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        if ($slug === '') {
            $slug = 'category-' . time();
        }

        $check = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE slug = ? OR name = ?');
        $check->execute([$slug, $name]);
        if ((int) $check->fetchColumn() > 0) {
            jsonResponse(['success' => false, 'error' => 'A category with this name already exists.'], 409);
        }

        $stmt = $pdo->prepare('INSERT INTO categories (name, slug, color) VALUES (?, ?, ?)');
        $stmt->execute([$name, $slug, $color]);

        jsonResponse([
            'success' => true,
            'message' => 'Category created.',
            'data'    => [
                'id'                => (int) $pdo->lastInsertId(),
                'name'              => $name,
                'slug'              => $slug,
                'color'             => $color,
                'file_count'        => 0,
                'storage_used'      => 0,
                'formatted_storage' => '0 B',
            ],
        ], 201);
    }

    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Category request failed: ' . $e->getMessage()], 500);
}
