
<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $user = require_login($pdo);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Invalid request method.');
    }

    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        throw new RuntimeException('Invalid dashboard data.');
    }

    // CSRF validation
    $token = $input['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals((string)$_SESSION['csrf_token'], $token)
    ) {
        throw new RuntimeException('Security token expired. Please refresh the page.');
    }

    $title = trim((string)($input['title'] ?? ''));
    $description = trim((string)($input['description'] ?? ''));
    $category = trim((string)($input['category'] ?? 'Sales Analytics'));

    if ($title === '') {
        throw new RuntimeException('Please enter a dashboard name.');
    }

    if (mb_strlen($title) > 80) {
        throw new RuntimeException('Dashboard name is too long.');
    }

    if (mb_strlen($description) > 220) {
        throw new RuntimeException('Description is too long.');
    }

    $dashboardId = filter_var(
        $input['dashboard_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $configData = $input['config'] ?? [];

    if (!is_array($configData)) {
        throw new RuntimeException('Invalid dashboard settings.');
    }

    // Accept dataset_id from either location.
    $datasetId = filter_var(
        $input['dataset_id'] ?? $configData['dataset_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$datasetId || $datasetId < 1) {
        throw new RuntimeException('Please select a valid dataset.');
    }

    // Verify dataset ownership.
    $stmt = $pdo->prepare("
        SELECT id
        FROM datasets
        WHERE id = ?
          AND user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$datasetId, $user['id']]);

    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Selected dataset was not found.');
    }

    $configData['dataset_id'] = $datasetId;

    $configJson = json_encode(
        $configData,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($configJson === false) {
        throw new RuntimeException('Unable to save dashboard settings.');
    }

    if ($dashboardId) {
        // Update existing dashboard.
        $stmt = $pdo->prepare("
            SELECT id
            FROM dashboards
            WHERE id = ?
              AND user_id = ?
              AND deleted_at IS NULL
            LIMIT 1
        ");

        $stmt->execute([$dashboardId, $user['id']]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Dashboard not found.');
        }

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
            $configJson,
            $dashboardId,
            $user['id']
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Dashboard updated successfully!',
            'dashboard_id' => $dashboardId
        ]);

    } else {
        // Create new dashboard.
        $stmt = $pdo->prepare("
            INSERT INTO dashboards (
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
            $configJson
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Dashboard saved successfully!',
            'dashboard_id' => $pdo->lastInsertId()
        ]);
    }

} catch (Throwable $e) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
