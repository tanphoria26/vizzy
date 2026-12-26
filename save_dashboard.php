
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
    $datasetId = filter_var(
        $input['dataset_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($title === '') {
        throw new Exception('Please enter a dashboard name.');
    }

    if (!$datasetId) {
        throw new Exception('Please select a valid dataset.');
    }

    // Confirm that this dataset belongs to the logged-in user.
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

    // Store all dashboard settings as JSON.
  $configData = $input['config'] ?? [];

// Save the selected dataset ID together with dashboard settings.
$configData['dataset_id'] = $datasetId;

$config = json_encode(
    $configData,
    JSON_UNESCAPED_UNICODE
);

    if ($config === false) {
        throw new Exception('Unable to encode dashboard settings.');
    }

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
        $input['category'] ?? 'sales',
        $config
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Dashboard saved successfully!',
        'dashboard_id' => $pdo->lastInsertId()
    ]);

} catch (Exception $e) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
