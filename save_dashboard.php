
<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

try {
    $user = require_login($pdo);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method.');
    }

    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        throw new Exception('Invalid dashboard data.');
    }

    $title = trim($input['title'] ?? '');
    $description = trim($input['description'] ?? '');
    $dashboardId = filter_var(
        $input['dashboard_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($title === '') {
        throw new Exception('Please enter a dashboard name.');
    }

    // Get existing dashboard configuration when updating.
    if ($dashboardId) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM dashboards
            WHERE id = ?
              AND user_id = ?
              AND deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([$dashboardId, $user['id']]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            throw new Exception('Dashboard not found.');
        }

        $oldConfig = json_decode(
            $existing['dashboard_config'] ?? '{}',
            true
        );

        if (!is_array($oldConfig)) {
            $oldConfig = [];
        }

        $configData = $input['config'] ?? $oldConfig;

        if (!is_array($configData)) {
            throw new Exception('Invalid dashboard settings.');
        }

        $datasetId = filter_var(
            $configData['dataset_id'] ?? $oldConfig['dataset_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $category = $input['category'] ?? $existing['template_key'];

    } else {
        $configData = $input['config'] ?? [];

        if (!is_array($configData)) {
            throw new Exception('Invalid dashboard settings.');
        }

        $datasetId = filter_var(
            $input['dataset_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $category = $input['category'] ?? 'sales';
    }

    if (!$datasetId) {
        throw new Exception('Please select a valid dataset.');
    }

    // Confirm dataset ownership.
    $check = $pdo->prepare("
        SELECT id
        FROM datasets
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $check->execute([$datasetId, $user['id']]);

    if (!$check->fetch()) {
        throw new Exception('Selected dataset was not found.');
    }

    $configData['dataset_id'] = $datasetId;

    $config = json_encode(
        $configData,
        JSON_UNESCAPED_UNICODE
    );

    if ($config === false) {
        throw new Exception('Unable to encode dashboard settings.');
    }

    if ($dashboardId) {

        // UPDATE EXISTING DASHBOARD
        $stmt = $pdo->prepare("
            UPDATE dashboards
            SET title = ?,
                description = ?,
                template_key = ?,
                dashboard_config = ?,
                updated_at = NOW()
            WHERE id = ?
              AND user_id = ?
        ");

        $stmt->execute([
            $title,
            $description,
            $category,
            $config,
            $dashboardId,
            $user['id']
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Dashboard updated successfully!',
            'dashboard_id' => $dashboardId
        ]);

    } else {

        // CREATE NEW DASHBOARD
        $stmt = $pdo->prepare("
            INSERT INTO dashboards
            (
                user_id,
                title,
                description,
                template_key,
                dashboard_config,
                is_favorite,
                created_at,
                updated_at
            )
            VALUES (?, ?, ?, ?, ?, 0, NOW(), NOW())
        ");

        $stmt->execute([
            $user['id'],
            $title,
            $description,
            $category,
            $config
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Dashboard saved successfully!',
            'dashboard_id' => $pdo->lastInsertId()
        ]);
    }

} catch (Exception $e) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
