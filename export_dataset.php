
<?php
require_once 'config.php';

$user = require_login($pdo);

// Get dataset ID
$datasetId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$datasetId || $datasetId < 1) {
    exit('Invalid dataset ID.');
}

// Get dataset belonging to logged-in user
$stmt = $pdo->prepare("
    SELECT *
    FROM datasets
    WHERE id = ? AND user_id = ?
    LIMIT 1
");

$stmt->execute([
    $datasetId,
    $user['id']
]);

$dataset = $stmt->fetch();

if (!$dataset) {
    exit('Dataset not found or access denied.');
}

// CSV files only
if (strtolower($dataset['file_type']) !== 'csv') {
    exit('Only CSV datasets can be exported.');
}

// Locate uploaded CSV file
$storedFilename = basename($dataset['stored_filename']);

$filePath = __DIR__ . '/uploads/datasets/' . $storedFilename;

if (!is_file($filePath) || !is_readable($filePath)) {
    exit('Dataset file could not be found.');
}

// Create a safe download filename
$downloadName = preg_replace(
    '/[^A-Za-z0-9_-]/',
    '_',
    pathinfo($dataset['dataset_name'], PATHINFO_FILENAME)
);

if ($downloadName === '') {
    $downloadName = 'vizzy_dataset';
}

$downloadName .= '.csv';

// Set download headers
header('Content-Type: text/csv; charset=UTF-8');

header(
    'Content-Disposition: attachment; filename="' .
    $downloadName . '"'
);

header('Pragma: no-cache');
header('Expires: 0');

// Open CSV file
$handle = fopen($filePath, 'r');

if ($handle === false) {
    exit('Unable to open dataset.');
}

// Add UTF-8 BOM for Excel compatibility
echo "\xEF\xBB\xBF";


// Stream every CSV row
$output = fopen('php://output', 'w');

while (
    ($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false
) {

    fputcsv(
        $output,
        $row,
        ',',
        '"',
        '\\'
    );
}

fclose($output);
fclose($handle);

exit;

