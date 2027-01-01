<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) json_response(400, ['error'=>'Invalid dashboard ID.']);
try {
    $stmt = db()->prepare('SELECT id,title,source_name,source_type,data_json,config_json,created_at FROM dashboards WHERE id=?');
    $stmt->execute([$id]); $row = $stmt->fetch();
    if (!$row) json_response(404, ['error'=>'Dashboard not found.']);
    json_response(200, ['dashboard'=>[
        'id'=>(int)$row['id'],'title'=>$row['title'],'source'=>$row['source_name'],'source_type'=>$row['source_type'],
        'data'=>json_decode($row['data_json'],true),'config'=>json_decode($row['config_json'] ?: '{}',true),
        'created_at'=>$row['created_at']
    ]]);
} catch (Throwable $e) { json_response(500, ['error'=>'Unable to load this dashboard.']); }
