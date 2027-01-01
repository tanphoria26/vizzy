<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $rows = db()->query('SELECT id,title,source_name,source_type,created_at,updated_at FROM dashboards ORDER BY updated_at DESC LIMIT 100')->fetchAll();
        json_response(200, ['dashboards'=>$rows]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        verify_csrf();
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$id) json_response(400, ['error'=>'Invalid dashboard ID.']);
        $stmt = db()->prepare('DELETE FROM dashboards WHERE id=?'); $stmt->execute([$id]);
        json_response(200, ['deleted'=>$stmt->rowCount()>0]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT);
        $config = $body['config'] ?? [];
        if (!$id || !is_array($config)) json_response(400, ['error'=>'Invalid save request.']);
        $stmt = db()->prepare('UPDATE dashboards SET config_json=? WHERE id=?');
        $stmt->execute([json_encode($config), $id]);
        json_response(200, ['saved'=>true]);
    }
    json_response(405, ['error'=>'Method not allowed.']);
} catch (Throwable $e) { json_response(500, ['error'=>'Unable to access dashboard storage. Check your database setup.']); }
