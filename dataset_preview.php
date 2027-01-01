<?php
require_once __DIR__ . '/config.php';

$user = require_login($pdo);

$pageTitle = 'Data Cleaning';

$error = '';
$success = '';
$dataset = null;

$headers = [];
$previewRows = [];
$duplicateRows = [];

$totalRows = 0;
$filteredRows = 0;
$totalColumns = 0;
$totalPages = 1;

$recordsPerPage = 50;
$currentPage = max(1, (int)($_GET['page'] ?? 1));

$searchTerm = trim($_GET['search'] ?? '');
$selectedColumn = (string)($_GET['column'] ?? 'all');

$sortColumn = (string)($_GET['sort_by'] ?? 'none');
$sortOrder = strtolower($_GET['sort_order'] ?? 'asc');

if (!in_array($sortOrder, ['asc', 'desc'], true)) {
    $sortOrder = 'asc';
}

$datasetId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$aiReport = null;
$aiCleaningResult = null;


/* =========================================
   HELPER FUNCTIONS
========================================= */

function getOwnedDataset($pdo, $datasetId, $userId)
{
    $stmt = $pdo->prepare("
        SELECT *
        FROM datasets
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$datasetId, $userId]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function isEmptyCsvRow($row)
{
    foreach ($row as $value) {
        if (trim((string)$value) !== '') {
            return false;
        }
    }

    return true;
}

function normalizeCsvRow($row, $columnCount)
{
    $row = array_slice($row, 0, $columnCount);

    while (count($row) < $columnCount) {
        $row[] = '';
    }

    return $row;
}

function getDatasetFilePath($dataset)
{
    $filename = basename($dataset['stored_filename']);

    return __DIR__ . '/uploads/datasets/' . $filename;
}

function scanCsvQuality($filePath)
{
    $result = [
        'rows' => 0,
        'columns' => 0,
        'missing_cells' => 0,
        'duplicate_rows' => 0,
        'whitespace_cells' => 0,
        'total_cells' => 0,
        'score' => 100
    ];

    $handle = fopen($filePath, 'r');

    if (!$handle) {
        return $result;
    }

    $headers = fgetcsv($handle, 0, ',', '"', '\\');

    if ($headers === false) {
        fclose($handle);
        return $result;
    }

    if (isset($headers[0])) {
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
    }

    $columnCount = count($headers);
    $result['columns'] = $columnCount;

    $seen = [];

    while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {

        $row = normalizeCsvRow($row, $columnCount);

        if (isEmptyCsvRow($row)) {
            continue;
        }

        $result['rows']++;

        foreach ($row as $value) {

            $value = (string)$value;

            $result['total_cells']++;

            if (trim($value) === '') {
                $result['missing_cells']++;
            }

            if ($value !== trim($value)) {
                $result['whitespace_cells']++;
            }

            if (preg_match('/\s{2,}/u', $value)) {
                $result['whitespace_cells']++;
            }
        }

        $rowKey = serialize($row);

        if (isset($seen[$rowKey])) {
            $result['duplicate_rows']++;
        } else {
            $seen[$rowKey] = true;
        }
    }

    fclose($handle);

    $totalCells = max(1, $result['total_cells']);

    $missingRate = $result['missing_cells'] / $totalCells;
    $duplicateRate = $result['duplicate_rows'] / max(1, $result['rows']);
    $whitespaceRate = $result['whitespace_cells'] / $totalCells;

    $score = 100
        - ($missingRate * 50)
        - ($duplicateRate * 30)
        - ($whitespaceRate * 20);

    $result['score'] = max(0, min(100, round($score)));

    return $result;
}

function cleanCsvToNewFile($sourcePath, $destinationPath, $removeDuplicates, $trimWhitespace)
{
    $input = fopen($sourcePath, 'r');
    $output = fopen($destinationPath, 'w');

    if (!$input || !$output) {
        if ($input) fclose($input);
        if ($output) fclose($output);
        return false;
    }

    $headers = fgetcsv($input, 0, ',', '"', '\\');

    if ($headers === false) {
        fclose($input);
        fclose($output);
        return false;
    }

    fputcsv($output, $headers, ',', '"', '\\');

    $columnCount = count($headers);
    $seen = [];

    $rowCount = 0;
    $removedDuplicates = 0;
    $trimmedCells = 0;

    while (($row = fgetcsv($input, 0, ',', '"', '\\')) !== false) {

        $row = normalizeCsvRow($row, $columnCount);

        if (isEmptyCsvRow($row)) {
            continue;
        }

        if ($trimWhitespace) {

            foreach ($row as $index => $value) {

                $cleanValue = preg_replace('/\s+/u', ' ', trim((string)$value));

                if ($cleanValue !== $value) {
                    $trimmedCells++;
                }

                $row[$index] = $cleanValue;
            }
        }

        if ($removeDuplicates) {

            $rowKey = serialize($row);

            if (isset($seen[$rowKey])) {
                $removedDuplicates++;
                continue;
            }

            $seen[$rowKey] = true;
        }

        fputcsv($output, $row, ',', '"', '\\');

        $rowCount++;
    }

    fclose($input);
    fclose($output);

    return [
        'row_count' => $rowCount,
        'removed_duplicates' => $removedDuplicates,
        'trimmed_cells' => $trimmedCells
    ];
}


/* =========================================
   HANDLE POST ACTIONS
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    $postDatasetId = filter_input(
        INPUT_POST,
        'dataset_id',
        FILTER_VALIDATE_INT
    );

    if (!$postDatasetId || $postDatasetId < 1) {

        $error = 'Invalid dataset ID.';

    } else {

        $postDataset = getOwnedDataset(
            $pdo,
            $postDatasetId,
            $user['id']
        );

        if (!$postDataset) {

            $error = 'Dataset not found.';

        } elseif (strtolower($postDataset['file_type']) !== 'csv') {

            $error = 'Only CSV datasets are supported.';

        } else {

            $filePath = getDatasetFilePath($postDataset);

            if (!is_file($filePath) || !is_readable($filePath)) {

                $error = 'Dataset file could not be found.';

            } else {

                $isEditableCopy = !empty($postDataset['parent_dataset_id']);

                /* ---------------------------------
                   AI DATA CLEANING
                --------------------------------- */

                if ($action === 'ai_clean') {

                    $removeDuplicates = isset($_POST['remove_duplicates']);
                    $trimWhitespace = isset($_POST['trim_whitespace']);

                    if (!$removeDuplicates && !$trimWhitespace) {

                        $error = 'Please select at least one cleaning action.';

                    } else {

                        $folder = __DIR__ . '/uploads/datasets/';

                        if (!is_dir($folder)) {
                            mkdir($folder, 0775, true);
                        }

                        $newFilename = bin2hex(random_bytes(16)) . '.csv';
                        $newPath = $folder . $newFilename;

                        $cleanResult = cleanCsvToNewFile(
                            $filePath,
                            $newPath,
                            $removeDuplicates,
                            $trimWhitespace
                        );

                        if ($cleanResult === false) {

                            $error = 'Unable to clean the CSV file.';

                        } else {

                            $originalName = pathinfo(
                                $postDataset['original_filename'],
                                PATHINFO_FILENAME
                            );

                            $newDatasetName = $postDataset['dataset_name']
                                . ' - AI Cleaned';

                            $relativePath = 'uploads/datasets/' . $newFilename;

                            try {

                                $pdo->beginTransaction();

                                $stmt = $pdo->prepare("
                                    INSERT INTO datasets (
                                        user_id,
                                        dataset_name,
                                        original_filename,
                                        stored_filename,
                                        file_path,
                                        file_type,
                                        file_size,
                                        row_count,
                                        column_count,
                                        source_type,
                                        source_url,
                                        content_json,
                                        parent_dataset_id,
                                        file_name,
                                        data_type
                                    ) VALUES (
                                        ?, ?, ?, ?, ?, 'csv', ?, ?, ?,
                                        'csv', ?, ?, ?, ?, 'other'
                                    )
                                ");

                                $stmt->execute([
                                    $user['id'],
                                    $newDatasetName,
                                    $postDataset['original_filename'],
                                    $newFilename,
                                    $relativePath,
                                    filesize($newPath),
                                    $cleanResult['row_count'],
                                    (int)$postDataset['column_count'],
                                    $relativePath,
                                    json_encode([
                                        'cleaned_from' => $postDatasetId,
                                        'cleaning_type' => 'rule_based_ai',
                                        'removed_duplicates' => $cleanResult['removed_duplicates'],
                                        'trimmed_cells' => $cleanResult['trimmed_cells']
                                    ]),
                                    $postDatasetId,
                                    $postDataset['original_filename']
                                ]);

                                $newDatasetId = $pdo->lastInsertId();

                                $pdo->commit();

                                header(
                                    'Location: dataset_preview.php?' .
                                    http_build_query([
                                        'id' => $newDatasetId,
                                        'ai_cleaned' => 1
                                    ])
                                );

                                exit;

                            } catch (Exception $e) {

                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }

                                if (is_file($newPath)) {
                                    unlink($newPath);
                                }

                                $error = 'Unable to save cleaned dataset: ' . $e->getMessage();
                            }
                        }
                    }
                }

                /* ---------------------------------
                   MANUAL ACTIONS
                   Only editable copies can be changed.
                --------------------------------- */

                elseif (!$isEditableCopy) {

                    $error = 'Original datasets cannot be modified. Create an editable copy first.';

                } elseif ($action === 'remove_duplicates') {

                    $input = fopen($filePath, 'r');

                    if (!$input) {

                        $error = 'Unable to read dataset.';

                    } else {

                        $header = fgetcsv($input, 0, ',', '"', '\\');

                        $tempPath = tempnam(
                            __DIR__ . '/uploads/datasets',
                            'csv_'
                        );

                        $output = $tempPath ? fopen($tempPath, 'w') : false;

                        if (!$header || !$output) {

                            $error = 'Unable to prepare dataset changes.';

                            fclose($input);

                            if ($output) fclose($output);
                            if ($tempPath && is_file($tempPath)) unlink($tempPath);

                        } else {

                            fputcsv($output, $header, ',', '"', '\\');

                            $seen = [];
                            $removed = 0;
                            $remaining = 0;

                            while (($row = fgetcsv($input, 0, ',', '"', '\\')) !== false) {

                                $row = normalizeCsvRow($row, count($header));

                                if (isEmptyCsvRow($row)) {
                                    continue;
                                }

                                $key = serialize($row);

                                if (isset($seen[$key])) {
                                    $removed++;
                                    continue;
                                }

                                $seen[$key] = true;

                                fputcsv($output, $row, ',', '"', '\\');
                                $remaining++;
                            }

                            fclose($input);
                            fclose($output);

                            if (copy($tempPath, $filePath)) {

                                $stmt = $pdo->prepare("
                                    UPDATE datasets
                                    SET file_size = ?, row_count = ?, column_count = ?
                                    WHERE id = ? AND user_id = ?
                                ");

                                $stmt->execute([
                                    filesize($filePath),
                                    $remaining,
                                    count($header),
                                    $postDatasetId,
                                    $user['id']
                                ]);

                                unlink($tempPath);

                                header(
                                    'Location: dataset_preview.php?' .
                                    http_build_query([
                                        'id' => $postDatasetId,
                                        'duplicates_removed' => $removed
                                    ])
                                );

                                exit;

                            } else {

                                $error = 'Unable to save changes.';
                                unlink($tempPath);
                            }
                        }
                    }
                }

                elseif ($action === 'add_row') {

                    $input = fopen($filePath, 'r');
                    $header = $input ? fgetcsv($input, 0, ',', '"', '\\') : false;

                    if (!$input || !$header) {

                        $error = 'Unable to read dataset.';

                    } else {

                        $newRow = [];

                        foreach ($header as $index => $column) {
                            $value = $_POST['new_row'][$index] ?? '';
                            $newRow[] = is_scalar($value) ? (string)$value : '';
                        }

                        $outputPath = tempnam(__DIR__ . '/uploads/datasets', 'csv_');
                        $output = $outputPath ? fopen($outputPath, 'w') : false;

                        if (!$output) {

                            $error = 'Unable to prepare dataset changes.';

                        } else {

                            fputcsv($output, $header, ',', '"', '\\');

                            $count = 0;

                            while (($row = fgetcsv($input, 0, ',', '"', '\\')) !== false) {
                                fputcsv($output, $row, ',', '"', '\\');
                                if (!isEmptyCsvRow($row)) $count++;
                            }

                            fputcsv($output, $newRow, ',', '"', '\\');

                            fclose($input);
                            fclose($output);

                            if (copy($outputPath, $filePath)) {

                                $stmt = $pdo->prepare("
                                    UPDATE datasets
                                    SET file_size = ?, row_count = ?, column_count = ?
                                    WHERE id = ? AND user_id = ?
                                ");

                                $stmt->execute([
                                    filesize($filePath),
                                    $count + 1,
                                    count($header),
                                    $postDatasetId,
                                    $user['id']
                                ]);

                                unlink($outputPath);

                                header("Location: dataset_preview.php?id=$postDatasetId&added=1");
                                exit;

                            } else {

                                $error = 'Unable to save new row.';
                                unlink($outputPath);
                            }
                        }
                    }
                }

                elseif ($action === 'delete_row' || $action === 'edit_cell') {

                    $rowIndex = filter_input(
                        INPUT_POST,
                        'row_index',
                        FILTER_VALIDATE_INT
                    );

                    $columnIndex = filter_input(
                        INPUT_POST,
                        'column_index',
                        FILTER_VALIDATE_INT
                    );

                    $input = fopen($filePath, 'r');

                    if (!$input) {

                        $error = 'Unable to read dataset.';

                    } else {

                        $header = fgetcsv($input, 0, ',', '"', '\\');

                        $tempPath = tempnam(__DIR__ . '/uploads/datasets', 'csv_');
                        $output = $tempPath ? fopen($tempPath, 'w') : false;

                        if (!$header || !$output) {

                            $error = 'Unable to prepare dataset changes.';

                        } else {

                            fputcsv($output, $header, ',', '"', '\\');

                            $currentIndex = 0;
                            $rowCount = 0;

                            while (($row = fgetcsv($input, 0, ',', '"', '\\')) !== false) {

                                $row = normalizeCsvRow($row, count($header));

                                if ($currentIndex === $rowIndex && $action === 'delete_row') {
                                    $currentIndex++;
                                    continue;
                                }

                                if (
                                    $currentIndex === $rowIndex &&
                                    $action === 'edit_cell' &&
                                    isset($header[$columnIndex])
                                ) {
                                    $newValue = $_POST['new_value'] ?? '';
                                    $row[$columnIndex] = is_scalar($newValue)
                                        ? (string)$newValue
                                        : '';
                                }

                                fputcsv($output, $row, ',', '"', '\\');

                                if (!isEmptyCsvRow($row)) {
                                    $rowCount++;
                                }

                                $currentIndex++;
                            }

                            fclose($input);
                            fclose($output);

                            if (copy($tempPath, $filePath)) {

                                $stmt = $pdo->prepare("
                                    UPDATE datasets
                                    SET file_size = ?, row_count = ?, column_count = ?
                                    WHERE id = ? AND user_id = ?
                                ");

                                $stmt->execute([
                                    filesize($filePath),
                                    $rowCount,
                                    count($header),
                                    $postDatasetId,
                                    $user['id']
                                ]);

                                unlink($tempPath);

                                $message = $action === 'delete_row'
                                    ? 'deleted=1'
                                    : 'updated=1';

                                header("Location: dataset_preview.php?id=$postDatasetId&$message");
                                exit;

                            } else {

                                $error = 'Unable to save dataset changes.';
                                unlink($tempPath);
                            }
                        }
                    }
                }

                else {
                    $error = 'Invalid action.';
                }
            }
        }
    }

    $datasetId = $postDatasetId;
}


/* =========================================
   SUCCESS MESSAGES
========================================= */

if (isset($_GET['updated'])) {
    $success = 'Cell value updated successfully!';
}

if (isset($_GET['added'])) {
    $success = 'New row added successfully!';
}

if (isset($_GET['deleted'])) {
    $success = 'Record deleted successfully!';
}

if (isset($_GET['duplicates_removed'])) {
    $success = (int)$_GET['duplicates_removed']
        . ' duplicate row(s) removed successfully!';
}

if (isset($_GET['ai_cleaned'])) {
    $success = 'AI Data Cleaning completed! Your cleaned dataset has been saved as a new editable copy.';
}


/* =========================================
   LOAD DATASET
========================================= */

if (!$datasetId || $datasetId < 1) {

    $error = 'Invalid dataset ID.';

} else {

    $dataset = getOwnedDataset($pdo, $datasetId, $user['id']);

    if (!$dataset) {

        $error = 'Dataset not found.';

    } elseif (strtolower($dataset['file_type']) !== 'csv') {

        $error = 'Data preview is currently available for CSV files only.';

    } else {

        $filePath = getDatasetFilePath($dataset);

        if (!is_file($filePath) || !is_readable($filePath)) {

            $error = 'Dataset file could not be found.';

        } else {

            $handle = fopen($filePath, 'r');

            $headers = fgetcsv($handle, 0, ',', '"', '\\');

            if ($headers === false) {

                $error = 'CSV file is empty.';

            } else {

                if (isset($headers[0])) {
                    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
                }

                $headers = array_map('trim', $headers);
                $totalColumns = count($headers);

                if (
                    $selectedColumn !== 'all' &&
                    (!ctype_digit($selectedColumn) || (int)$selectedColumn >= $totalColumns)
                ) {
                    $selectedColumn = 'all';
                }

                if (
                    $sortColumn !== 'none' &&
                    (!ctype_digit($sortColumn) || (int)$sortColumn >= $totalColumns)
                ) {
                    $sortColumn = 'none';
                }

                $matchesSearch = function ($row) use ($searchTerm, $selectedColumn) {

                    if ($searchTerm === '') {
                        return true;
                    }

                    if ($selectedColumn === 'all') {

                        foreach ($row as $value) {
                            if (stripos((string)$value, $searchTerm) !== false) {
                                return true;
                            }
                        }

                        return false;
                    }

                    return stripos(
                        (string)($row[(int)$selectedColumn] ?? ''),
                        $searchTerm
                    ) !== false;
                };

                $allPreviewRows = [];
                $rowIndex = 0;

                while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {

                    if (isEmptyCsvRow($row)) {
                        continue;
                    }

                    $totalRows++;

                    if ($matchesSearch($row)) {

                        $filteredRows++;

                        $allPreviewRows[] = [
                            'row_index' => $rowIndex,
                            'values' => normalizeCsvRow($row, $totalColumns)
                        ];
                    }

                    $rowIndex++;
                }

                fclose($handle);

                if ($sortColumn !== 'none') {

                    $columnIndex = (int)$sortColumn;

                    usort($allPreviewRows, function ($a, $b) use ($columnIndex, $sortOrder) {

                        $valueA = $a['values'][$columnIndex] ?? '';
                        $valueB = $b['values'][$columnIndex] ?? '';

                        if (is_numeric($valueA) && is_numeric($valueB)) {
                            $comparison = (float)$valueA <=> (float)$valueB;
                        } else {
                            $comparison = strnatcasecmp($valueA, $valueB);
                        }

                        return $sortOrder === 'asc' ? $comparison : -$comparison;
                    });
                }

                $totalPages = max(1, (int)ceil($filteredRows / $recordsPerPage));
                $currentPage = min($currentPage, $totalPages);

                $previewRows = array_slice(
                    $allPreviewRows,
                    ($currentPage - 1) * $recordsPerPage,
                    $recordsPerPage
                );
            }
        }
    }
}

$canEdit = (
    $dataset &&
    !empty($dataset['parent_dataset_id']) &&
    strtolower($dataset['file_type']) === 'csv'
);


/* =========================================
   AI ANALYSIS
========================================= */

if (
    $dataset &&
    !$error &&
    isset($_GET['ai_analyze']) &&
    $_GET['ai_analyze'] == '1'
) {
    $aiReport = scanCsvQuality($filePath);
}


/* =========================================
   DUPLICATE PREVIEW
========================================= */

if (
    $dataset &&
    $canEdit &&
    isset($_GET['show_duplicates']) &&
    $_GET['show_duplicates'] == '1'
) {

    $handle = fopen($filePath, 'r');
    $duplicateHeaders = fgetcsv($handle, 0, ',', '"', '\\');

    if ($duplicateHeaders !== false) {

        $seen = [];
        $number = 0;

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {

            $number++;

            $row = normalizeCsvRow($row, count($duplicateHeaders));

            if (isEmptyCsvRow($row)) {
                continue;
            }

            $key = serialize($row);

            if (isset($seen[$key])) {

                $duplicateRows[] = [
                    'row_number' => $number + 1,
                    'original_row' => $seen[$key] + 1,
                    'values' => $row
                ];

            } else {

                $seen[$key] = $number;
            }
        }
    }

    fclose($handle);
}

$paginationParams = [
    'id' => $datasetId,
    'search' => $searchTerm,
    'column' => $selectedColumn,
    'sort_by' => $sortColumn,
    'sort_order' => $sortOrder
];

require 'data_management_header.php';
?>
<style>
.view-page {
    width: 100%;
    color: #35212c;
}

.view-heading {
    margin-bottom: 25px;
}

.view-heading h1 {
    color: #76183f;
    font-size: 30px;
}

.view-heading .eyebrow {
    color: #9f2457;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1.5px;
}

.muted {
    color: #8a7180;
}

.view-card {
    background: #fff;
    border: 1px solid #f0dce6;
    border-radius: 16px;
    padding: 25px;
    margin: 22px 0;
    box-shadow: 0 5px 18px rgba(118,24,63,.05);
}

.view-card h2,
.view-card h3 {
    color: #76183f;
}

.dataset-stats {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 15px;
    margin: 22px 0;
}

.stat-box {
    background: #fff0f6;
    border: 1px solid #f0dce6;
    border-radius: 12px;
    padding: 18px;
}

.stat-box p {
    color: #8a7180;
}

.stat-box h2 {
    color: #9f2457;
    font-size: 27px;
    margin: 0;
}

.back-btn,
.export-btn,
.page-btn {
    display: inline-block;
    padding: 10px 18px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
}

.back-btn,
.export-btn {
    background: #9f2457;
    color: white;
}

.page-btn {
    border: 1px solid #f0dce6;
    color: #9f2457;
    margin: 3px;
}

.page-btn.active {
    background: #9f2457;
    color: white;
}

.view-alert {
    padding: 15px;
    border-radius: 8px;
    margin: 20px 0;
}

.view-alert.error {
    background: #fff0f0;
    color: #c0392b;
}

.view-alert.success {
    background: #fff0f6;
    color: #76183f;
    border: 1px solid #f0dce6;
}

.edit-notice,
.readonly-notice {
    padding: 13px;
    border-radius: 8px;
    font-size: 13px;
    margin-top: 15px;
}

.edit-notice {
    background: #fff0f6;
    color: #76183f;
    border: 1px solid #f0dce6;
}

.readonly-notice {
    background: #f8f4f6;
    color: #8a7180;
}

.search-form {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 20px;
    align-items: center;
}

.search-form input,
.search-form select {
    padding: 12px;
    border: 1px solid #e8cbd9;
    border-radius: 8px;
    font-size: 14px;
    min-width: 180px;
    flex: 1;
    background: #fff;
}

.search-btn,
.reset-btn,
.duplicate-btn {
    padding: 12px 20px;
    border-radius: 8px;
    border: none;
    text-decoration: none;
    font-weight: 600;
    cursor: pointer;
    font-size: 14px;
}

.search-btn,
.duplicate-btn {
    background: #9f2457;
    color: white;
}

.reset-btn {
    background: #fff0f6;
    color: #9f2457;
}

.search-info {
    color: #9f2457;
    font-size: 14px;
    margin-top: 15px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
    margin-top: 20px;
}

.dataset-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

.dataset-table th,
.dataset-table td {
    padding: 13px;
    border-bottom: 1px solid #f0dce6;
    text-align: left;
    font-size: 14px;
}

.dataset-table th {
    background: #fff0f6;
    color: #76183f;
}

.dataset-table tr:hover {
    background: #fff8fb;
}

.cell-edit-form {
    display: flex;
    gap: 6px;
    min-width: 160px;
}

.cell-edit-form input,
.add-row-field input {
    width: 100%;
    min-width: 90px;
    padding: 8px;
    border: 1px solid #e8cbd9;
    border-radius: 6px;
}

.cell-save-btn,
.delete-row-btn {
    padding: 8px 12px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
}

.cell-save-btn {
    background: #9f2457;
    color: white;
}

.delete-row-btn {
    background: #c83d63;
    color: white;
}

.add-row-card,
.duplicate-card {
    background: #fff8fb;
    border: 1px solid #f0dce6;
    padding: 22px;
    border-radius: 12px;
    margin: 20px 0;
}

.add-row-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(180px,1fr));
    gap: 15px;
    margin: 20px 0;
}

.add-row-field label {
    display: block;
    font-weight: 600;
    margin-bottom: 7px;
    color: #76183f;
}

.add-row-field input {
    box-sizing: border-box;
}

.duplicate-result {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid #f0dce6;
}

.pagination {
    margin-top: 22px;
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

/* AI DATA CLEANING */

.ai-card {
    background: linear-gradient(135deg,#fff8fb,#fff0f6);
    border: 1px solid #edc6d8;
    border-radius: 16px;
    padding: 25px;
    margin: 22px 0;
}

.ai-heading {
    display: flex;
    align-items: center;
    gap: 12px;
}

.ai-icon {
    width: 48px;
    height: 48px;
    border-radius: 13px;
    background: #9f2457;
    color: white;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 23px;
}

.ai-heading h2 {
    color: #76183f;
    margin: 0;
}

.ai-description {
    color: #8a7180;
    line-height: 1.6;
    margin: 15px 0;
}

.ai-analyse-btn {
    display: inline-block;
    padding: 12px 20px;
    background: #9f2457;
    color: white;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 700;
    cursor: pointer;
}

.ai-report {
    background: white;
    border: 1px solid #f0dce6;
    border-radius: 12px;
    padding: 20px;
    margin-top: 20px;
}

.ai-score {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 20px;
}

.ai-score-number {
    font-size: 42px;
    font-weight: 800;
    color: #9f2457;
}

.ai-score-label {
    color: #8a7180;
    font-size: 13px;
}

.ai-metrics {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 12px;
    margin: 20px 0;
}

.ai-metric {
    background: #fff8fb;
    border: 1px solid #f0dce6;
    padding: 15px;
    border-radius: 10px;
}

.ai-metric strong {
    display: block;
    font-size: 24px;
    color: #9f2457;
}

.ai-metric span {
    color: #8a7180;
    font-size: 12px;
}

.ai-suggestion {
    padding: 13px;
    border: 1px solid #f0dce6;
    border-radius: 9px;
    margin: 10px 0;
    background: #fff8fb;
}

.ai-suggestion label {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    cursor: pointer;
}

.ai-suggestion input {
    margin-top: 4px;
    accent-color: #9f2457;
}

.ai-suggestion strong {
    color: #76183f;
}

.ai-note {
    background: #fff0f6;
    padding: 13px;
    border-radius: 8px;
    color: #76183f;
    font-size: 13px;
    margin-top: 15px;
}

@media(max-width:650px) {
    .dataset-stats,
    .ai-metrics {
        grid-template-columns: 1fr;
    }

    .view-card {
        padding: 18px;
    }

    .search-form {
        flex-direction: column;
        align-items: stretch;
    }

    .search-form input,
    .search-form select {
        width: 100%;
        box-sizing: border-box;
    }

    .ai-score {
        align-items: flex-start;
    }
}
</style>


<section class="view-page">

    <div class="view-heading">
        <p class="eyebrow">DATA MANAGEMENT / DATA PREPARATION</p>
        <h1>Data Cleaning</h1>
        <p class="muted">
            Analyse, clean and prepare your uploaded dataset by identifying
            data quality issues, removing duplicate records and correcting
            inconsistent data before using it for business analytics.
        </p>
    </div>

    <a href="data_upload.php" class="back-btn">
        ← Back to Upload Dataset
    </a>

    <?php if ($success): ?>
        <div class="view-alert success">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="view-alert error">
            <?= e($error) ?>
        </div>

    <?php elseif ($dataset): ?>

        <!-- DATASET INFORMATION -->

        <div class="view-card">

            <h2><?= e($dataset['dataset_name']) ?></h2>

            <p class="muted">
                <?= e($dataset['original_filename']) ?>
            </p>

            <div class="dataset-stats">

                <div class="stat-box">
                    <p>Total Records</p>
                    <h2><?= number_format($totalRows) ?></h2>
                    <span>Rows</span>
                </div>

                <div class="stat-box">
                    <p>Total Columns</p>
                    <h2><?= number_format($totalColumns) ?></h2>
                    <span>Columns</span>
                </div>

            </div>

            <p>
                <strong>File Format:</strong>
                <?= strtoupper(e($dataset['file_type'])) ?>
            </p>

            <p>
                <strong>File Size:</strong>
                <?= number_format($dataset['file_size'] / 1024, 2) ?> KB
            </p>

            <p>
                <strong>Uploaded At:</strong>
                <?= e($dataset['uploaded_at']) ?>
            </p>

            <div style="margin-top:20px">
                <a
                    href="export_dataset.php?id=<?= (int)$datasetId ?>"
                    class="export-btn"
                >
                    ↓ Export Dataset (CSV)
                </a>
            </div>

            <?php if ($canEdit): ?>

                <div class="edit-notice">
                    <strong>Editable Copy:</strong>
                    You can edit cells, add records, delete records and manage duplicates.
                </div>

            <?php else: ?>

                <div class="readonly-notice">
                    <strong>Read-only dataset:</strong>
                    Your original dataset will not be modified by AI cleaning.
                    Cleaning results are saved as a new copy.
                </div>

            <?php endif; ?>

        </div>


        <!-- AI DATA CLEANING -->

        <div class="ai-card">

            <div class="ai-heading">

                <div class="ai-icon">✦</div>

                <div>
                    <h2>Vizzy AI Data Cleaning</h2>
                    <p class="muted" style="margin:4px 0">
                        Automatic Data Quality Analysis
                    </p>
                </div>

            </div>

            <p class="ai-description">
                Let Vizzy analyse your dataset and identify potential data
                quality problems. Review the suggestions and choose which
                cleaning actions you want to apply.
            </p>

            <a
                href="dataset_preview.php?id=<?= (int)$datasetId ?>&ai_analyze=1"
                class="ai-analyse-btn"
            >
                ✦ Analyse Dataset
            </a>

            <?php if ($aiReport): ?>

                <div class="ai-report">

                    <h3>Data Quality Analysis</h3>

                    <div class="ai-score">

                        <div class="ai-score-number">
                            <?= (int)$aiReport['score'] ?>%
                        </div>

                        <div>
                            <strong>Data Quality Score</strong>

                            <p class="ai-score-label">
                                Calculated from missing values,
                                duplicate rows and whitespace issues.
                            </p>
                        </div>

                    </div>

                    <div class="ai-metrics">

                        <div class="ai-metric">
                            <strong>
                                <?= number_format($aiReport['missing_cells']) ?>
                            </strong>
                            <span>Missing Cells</span>
                        </div>

                        <div class="ai-metric">
                            <strong>
                                <?= number_format($aiReport['duplicate_rows']) ?>
                            </strong>
                            <span>Duplicate Rows</span>
                        </div>

                        <div class="ai-metric">
                            <strong>
                                <?= number_format($aiReport['whitespace_cells']) ?>
                            </strong>
                            <span>Whitespace Issues</span>
                        </div>

                    </div>

                    <p>
                        <strong>Records analysed:</strong>
                        <?= number_format($aiReport['rows']) ?>
                    </p>

                    <p>
                        <strong>Columns analysed:</strong>
                        <?= number_format($aiReport['columns']) ?>
                    </p>

                    <h3>Cleaning Suggestions</h3>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="dataset_id"
                            value="<?= (int)$datasetId ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="ai_clean"
                        >

                        <div class="ai-suggestion">

                            <label>

                                <input
                                    type="checkbox"
                                    name="remove_duplicates"
                                    value="1"
                                    <?= $aiReport['duplicate_rows'] > 0 ? 'checked' : '' ?>
                                >

                                <span>
                                    <strong>Remove Duplicate Rows</strong><br>
                                    <small>
                                        Keep the first occurrence and remove
                                        repeated identical records.
                                        Detected: <?= (int)$aiReport['duplicate_rows'] ?>
                                    </small>
                                </span>

                            </label>

                        </div>

                        <div class="ai-suggestion">

                            <label>

                                <input
                                    type="checkbox"
                                    name="trim_whitespace"
                                    value="1"
                                    <?= $aiReport['whitespace_cells'] > 0 ? 'checked' : '' ?>
                                >

                                <span>
                                    <strong>Trim Extra Spaces</strong><br>
                                    <small>
                                        Remove leading and trailing spaces
                                        and reduce repeated spaces in text.
                                        Detected: <?= (int)$aiReport['whitespace_cells'] ?>
                                    </small>
                                </span>

                            </label>

                        </div>

                        <div class="ai-note">
                            <strong>Important:</strong>
                            Missing values are detected and reported,
                            but they will not be automatically filled.
                            This prevents Vizzy from inventing data.
                        </div>

                        <div style="margin-top:20px">

                            <button
                                type="submit"
                                class="ai-analyse-btn"
                                onclick="return confirm('Apply the selected cleaning actions and save the result as a new dataset copy?');"
                            >
                                ✦ Apply Cleaning & Save New Copy
                            </button>

                        </div>

                    </form>

                </div>

            <?php endif; ?>

        </div>


        <!-- DATASET RECORDS -->

        <div class="view-card">

            <h2>Dataset Preview</h2>

            <p class="muted">
                Showing <?= count($previewRows) ?>
                matching records on page <?= $currentPage ?>
                of <?= $totalPages ?>.
            </p>


            <!-- DUPLICATE DETECTION -->

            <?php if ($canEdit): ?>

                <div class="duplicate-card">

                    <h3>Find Duplicate Rows</h3>

                    <p class="muted">
                        Scan your dataset to identify duplicate records.
                        The first occurrence will be kept.
                    </p>

                    <form method="GET">

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int)$datasetId ?>"
                        >

                        <input
                            type="hidden"
                            name="show_duplicates"
                            value="1"
                        >

                        <button type="submit" class="duplicate-btn">
                            Find Duplicate Rows
                        </button>

                    </form>

                    <?php if (isset($_GET['show_duplicates'])): ?>

                        <div class="duplicate-result">

                            <h3>Duplicate Scan Results</h3>

                            <?php if (count($duplicateRows) > 0): ?>

                                <p>
                                    <strong>
                                        <?= count($duplicateRows) ?>
                                        duplicate row(s) found.
                                    </strong>
                                </p>

                                <div class="table-wrapper">

                                    <table class="dataset-table">

                                        <thead>
                                            <tr>
                                                <th>Duplicate Row</th>
                                                <th>Original Row</th>

                                                <?php foreach ($headers as $header): ?>
                                                    <th><?= e($header) ?></th>
                                                <?php endforeach; ?>

                                            </tr>
                                        </thead>

                                        <tbody>

                                            <?php foreach ($duplicateRows as $duplicate): ?>

                                                <tr>

                                                    <td>
                                                        <?= (int)$duplicate['row_number'] ?>
                                                    </td>

                                                    <td>
                                                        <?= (int)$duplicate['original_row'] ?>
                                                    </td>

                                                    <?php foreach ($headers as $index => $header): ?>
                                                        <td>
                                                            <?= e($duplicate['values'][$index] ?? '') ?>
                                                        </td>
                                                    <?php endforeach; ?>

                                                </tr>

                                            <?php endforeach; ?>

                                        </tbody>

                                    </table>

                                </div>

                                <form method="POST" style="margin-top:20px">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="dataset_id"
                                        value="<?= (int)$datasetId ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="remove_duplicates"
                                    >

                                    <button
                                        type="submit"
                                        class="delete-row-btn"
                                        onclick="return confirm('Remove all duplicate rows?');"
                                    >
                                        Remove Duplicate Rows
                                    </button>

                                </form>

                            <?php else: ?>

                                <p>
                                    No duplicate rows found!
                                </p>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </div>


                <!-- ADD NEW ROW -->

                <div class="add-row-card">

                    <h3>+ Add New Row</h3>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="dataset_id"
                            value="<?= (int)$datasetId ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="add_row"
                        >

                        <div class="add-row-grid">

                            <?php foreach ($headers as $index => $header): ?>

                                <div class="add-row-field">

                                    <label>
                                        <?= e($header) ?>
                                    </label>

                                    <input
                                        type="text"
                                        name="new_row[<?= (int)$index ?>]"
                                        placeholder="Enter <?= e($header) ?>"
                                        required
                                    >

                                </div>

                            <?php endforeach; ?>

                        </div>

                        <button type="submit" class="search-btn">
                            + Add New Row
                        </button>

                    </form>

                </div>

            <?php endif; ?>


            <!-- SEARCH -->

            <form method="GET" class="search-form">

                <input
                    type="hidden"
                    name="id"
                    value="<?= (int)$datasetId ?>"
                >

                <input
                    type="text"
                    name="search"
                    placeholder="Search dataset..."
                    value="<?= e($searchTerm) ?>"
                >

                <select name="column">

                    <option value="all">
                        All Columns
                    </option>

                    <?php foreach ($headers as $index => $header): ?>

                        <option
                            value="<?= $index ?>"
                            <?= $selectedColumn === (string)$index ? 'selected' : '' ?>
                        >
                            <?= e($header) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="search-btn">
                    Search
                </button>

                <a
                    href="dataset_preview.php?id=<?= (int)$datasetId ?>"
                    class="reset-btn"
                >
                    Reset
                </a>

            </form>


            <p class="search-info">
                <?= number_format($filteredRows) ?>
                matching records found out of
                <?= number_format($totalRows) ?> total records.
            </p>


            <!-- SORTING -->

            <div class="add-row-card">

                <h3>⇅ Sort & Arrange Data</h3>

                <form method="GET" class="search-form">

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int)$datasetId ?>"
                    >

                    <input
                        type="hidden"
                        name="search"
                        value="<?= e($searchTerm) ?>"
                    >

                    <input
                        type="hidden"
                        name="column"
                        value="<?= e($selectedColumn) ?>"
                    >

                    <select name="sort_by">

                        <option value="none">
                            Original Order
                        </option>

                        <?php foreach ($headers as $index => $header): ?>

                            <option
                                value="<?= $index ?>"
                                <?= $sortColumn === (string)$index ? 'selected' : '' ?>
                            >
                                <?= e($header) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <select name="sort_order">

                        <option value="asc" <?= $sortOrder === 'asc' ? 'selected' : '' ?>>
                            Ascending
                        </option>

                        <option value="desc" <?= $sortOrder === 'desc' ? 'selected' : '' ?>>
                            Descending
                        </option>

                    </select>

                    <button type="submit" class="search-btn">
                        Apply Sorting
                    </button>

                    <a
                        href="dataset_preview.php?id=<?= (int)$datasetId ?>"
                        class="reset-btn"
                    >
                        Reset Sorting
                    </a>

                </form>

            </div>


            <!-- DATA TABLE -->

            <?php if (count($previewRows) > 0): ?>

                <div class="table-wrapper">

                    <table class="dataset-table">

                        <thead>

                            <tr>

                                <?php foreach ($headers as $header): ?>
                                    <th><?= e($header) ?></th>
                                <?php endforeach; ?>

                                <?php if ($canEdit): ?>
                                    <th>Action</th>
                                <?php endif; ?>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($previewRows as $record): ?>

                                <tr>

                                    <?php foreach ($headers as $index => $header): ?>

                                        <td>

                                            <?php if ($canEdit): ?>

                                                <form method="POST" class="cell-edit-form">

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= e(csrf_token()) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="dataset_id"
                                                        value="<?= (int)$datasetId ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="row_index"
                                                        value="<?= (int)$record['row_index'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="column_index"
                                                        value="<?= (int)$index ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="edit_cell"
                                                    >

                                                    <input
                                                        type="text"
                                                        name="new_value"
                                                        value="<?= e($record['values'][$index] ?? '') ?>"
                                                    >

                                                    <button type="submit" class="cell-save-btn">
                                                        Save
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                <?= e($record['values'][$index] ?? '') ?>

                                            <?php endif; ?>

                                        </td>

                                    <?php endforeach; ?>


                                    <?php if ($canEdit): ?>

                                        <td>

                                            <form method="POST">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e(csrf_token()) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="dataset_id"
                                                    value="<?= (int)$datasetId ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="row_index"
                                                    value="<?= (int)$record['row_index'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete_row"
                                                >

                                                <button
                                                    type="submit"
                                                    class="delete-row-btn"
                                                    onclick="return confirm('Delete this record?');"
                                                >
                                                    Delete
                                                </button>

                                            </form>

                                        </td>

                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <!-- PAGINATION -->

                <?php if ($totalPages > 1): ?>

                    <div class="pagination">

                        <?php for (
                            $page = max(1, $currentPage - 2);
                            $page <= min($totalPages, $currentPage + 2);
                            $page++
                        ): ?>

                            <a
                                class="page-btn <?= $page === $currentPage ? 'active' : '' ?>"
                                href="?<?= e(http_build_query(array_merge(
                                    $paginationParams,
                                    ['page' => $page]
                                ))) ?>"
                            >
                                <?= $page ?>
                            </a>

                        <?php endfor; ?>

                    </div>

                <?php endif; ?>

            <?php else: ?>

                <p>No matching records found. Try another search.</p>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</section>

<?php require 'data_management_footer.php'; ?>