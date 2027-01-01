<?php
require_once 'config.php';

$user = require_login($pdo);

$pageTitle = 'View Dataset';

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


// ========================================
// HELPER FUNCTIONS
// ========================================

function getOwnedDataset($pdo, $datasetId, $userId)
{
    $stmt = $pdo->prepare("
        SELECT *
        FROM datasets
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$datasetId, $userId]);

    return $stmt->fetch();
}


function isEmptyCsvRow($row)
{
    return count(array_filter(
        $row,
        function ($value) {
            return trim((string)$value) !== '';
        }
    )) === 0;
}


function normalizeCsvRow($row, $columnCount)
{
    $row = array_slice($row, 0, $columnCount);

    while (count($row) < $columnCount) {
        $row[] = '';
    }

    return $row;
}
// ========================================
// HANDLE POST ACTIONS
// ========================================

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

        } elseif (empty($postDataset['parent_dataset_id'])) {

            $error = 'Original datasets cannot be modified.';

        } elseif (strtolower($postDataset['file_type']) !== 'csv') {

            $error = 'Only CSV datasets can be modified.';

        } else {

            $storedFilename = basename(
                $postDataset['stored_filename']
            );

            $filePath = __DIR__ . '/uploads/datasets/' . $storedFilename;

            if (!is_file($filePath) || !is_readable($filePath)) {

                $error = 'Dataset file could not be found.';

            } else {


                // ========================================
                // REMOVE DUPLICATE ROWS
                // ========================================

                if ($action === 'remove_duplicates') {

                    $input = fopen($filePath, 'r');

                    if (!$input) {

                        $error = 'Unable to read dataset.';

                    } else {

                        $header = fgetcsv($input, 0, ',', '"', '\\');

                        if ($header === false || count($header) === 0) {

                            $error = 'Invalid CSV header.';

                            fclose($input);

                        } else {

                            $tempPath = tempnam(
                                __DIR__ . '/uploads/datasets',
                                'csv_'
                            );

                            $output = $tempPath
                                ? fopen($tempPath, 'w')
                                : false;

                            if (!$output) {

                                $error = 'Unable to prepare dataset changes.';

                                fclose($input);

                                if ($tempPath && is_file($tempPath)) {
                                    unlink($tempPath);
                                }

                            } else {

                                fputcsv($output, $header, ',', '"', '\\');

                                $seenRows = [];
                                $removedCount = 0;
                                $remainingRows = 0;
                                $columnCount = count($header);

                                while (
                                    ($row = fgetcsv($input, 0, ',', '"', '\\')) !== false
                                ) {

                                    $row = normalizeCsvRow(
                                        $row,
                                        $columnCount
                                    );

                                    if (isEmptyCsvRow($row)) {

                                        fputcsv(
                                            $output,
                                            $row,
                                            ',',
                                            '"',
                                            '\\'
                                        );

                                        continue;
                                    }

                                    $rowKey = serialize($row);

                                    if (isset($seenRows[$rowKey])) {

                                        $removedCount++;

                                        continue;
                                    }

                                    $seenRows[$rowKey] = true;

                                    fputcsv(
                                        $output,
                                        $row,
                                        ',',
                                        '"',
                                        '\\'
                                    );

                                    $remainingRows++;
                                }

                                fclose($input);
                                fclose($output);

                                if (!copy($tempPath, $filePath)) {

                                    $error = 'Unable to save duplicate removal changes.';

                                } else {

                                    $stmt = $pdo->prepare("
                                        UPDATE datasets
                                        SET file_size = ?,
                                            row_count = ?,
                                            column_count = ?
                                        WHERE id = ? AND user_id = ?
                                    ");

                                    $stmt->execute([
                                        filesize($filePath),
                                        $remainingRows,
                                        $columnCount,
                                        $postDatasetId,
                                        $user['id']
                                    ]);

                                    unlink($tempPath);

                                    header(
                                        'Location: dataset_preview.php?' .
                                        http_build_query([
                                            'id' => $postDatasetId,
                                            'duplicates_removed' => $removedCount
                                        ])
                                    );

                                    exit;
                                }

                                if (is_file($tempPath)) {
                                    unlink($tempPath);
                                }
                            }
                        }
                    }
                }


                // ========================================
                // ADD NEW ROW
                // ========================================

                elseif ($action === 'add_row') {

                    $newRow = $_POST['new_row'] ?? [];

                    if (!is_array($newRow)) {

                        $error = 'Invalid row information.';

                    } else {

                        $input = fopen($filePath, 'r');

                        if (!$input) {

                            $error = 'Unable to read dataset.';

                        } else {

                            $header = fgetcsv($input, 0, ',', '"', '\\');

                            if ($header === false || count($header) === 0) {

                                $error = 'Invalid CSV header.';

                                fclose($input);

                            } elseif (count($newRow) !== count($header)) {

                                $error = 'Please fill in all column fields correctly.';

                                fclose($input);

                            } else {

                                $tempPath = tempnam(
                                    __DIR__ . '/uploads/datasets',
                                    'csv_'
                                );

                                $output = $tempPath
                                    ? fopen($tempPath, 'w')
                                    : false;

                                if (!$output) {

                                    $error = 'Unable to prepare dataset changes.';

                                    fclose($input);

                                    if ($tempPath && is_file($tempPath)) {
                                        unlink($tempPath);
                                    }

                                } else {

                                    fputcsv($output, $header, ',', '"', '\\');

                                    $rowCount = 0;

                                    while (
                                        ($row = fgetcsv($input, 0, ',', '"', '\\')) !== false
                                    ) {

                                        fputcsv($output, $row, ',', '"', '\\');

                                        if (!isEmptyCsvRow($row)) {
                                            $rowCount++;
                                        }
                                    }

                                    $cleanRow = [];

                                    for ($i = 0; $i < count($header); $i++) {

                                        $value = $newRow[$i] ?? '';

                                        if (!is_scalar($value)) {
                                            $value = '';
                                        }

                                        $cleanRow[] = (string)$value;
                                    }

                                    fputcsv(
                                        $output,
                                        $cleanRow,
                                        ',',
                                        '"',
                                        '\\'
                                    );

                                    $rowCount++;

                                    fclose($input);
                                    fclose($output);

                                    if (!copy($tempPath, $filePath)) {

                                        $error = 'Unable to save new record.';

                                    } else {

                                        $stmt = $pdo->prepare("
                                            UPDATE datasets
                                            SET file_size = ?,
                                                row_count = ?,
                                                column_count = ?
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

                                        header(
                                            'Location: dataset_preview.php?' .
                                            http_build_query([
                                                'id' => $postDatasetId,
                                                'added' => 1
                                            ])
                                        );

                                        exit;
                                    }

                                    if (is_file($tempPath)) {
                                        unlink($tempPath);
                                    }
                                }
                            }
                        }
                    }
                }


                // ========================================
                // DELETE ROW
                // ========================================

                elseif ($action === 'delete_row') {

                    $rowIndex = filter_input(
                        INPUT_POST,
                        'row_index',
                        FILTER_VALIDATE_INT
                    );

                    if (
                        $rowIndex === false ||
                        $rowIndex === null ||
                        $rowIndex < 0
                    ) {

                        $error = 'Invalid record selected.';

                    } else {

                        $input = fopen($filePath, 'r');

                        if (!$input) {

                            $error = 'Unable to read dataset.';

                        } else {

                            $header = fgetcsv($input, 0, ',', '"', '\\');

                            if ($header === false) {

                                $error = 'CSV file is empty.';

                                fclose($input);

                            } else {

                                $tempPath = tempnam(
                                    __DIR__ . '/uploads/datasets',
                                    'csv_'
                                );

                                $output = $tempPath
                                    ? fopen($tempPath, 'w')
                                    : false;

                                if (!$output) {

                                    $error = 'Unable to prepare dataset changes.';

                                    fclose($input);

                                    if ($tempPath && is_file($tempPath)) {
                                        unlink($tempPath);
                                    }

                                } else {

                                    fputcsv($output, $header, ',', '"', '\\');

                                    $currentRow = 0;
                                    $rowFound = false;
                                    $remainingRows = 0;

                                    while (
                                        ($row = fgetcsv($input, 0, ',', '"', '\\')) !== false
                                    ) {

                                        if ($currentRow === $rowIndex) {

                                            $rowFound = true;

                                        } else {

                                            fputcsv(
                                                $output,
                                                $row,
                                                ',',
                                                '"',
                                                '\\'
                                            );

                                            if (!isEmptyCsvRow($row)) {
                                                $remainingRows++;
                                            }
                                        }

                                        $currentRow++;
                                    }

                                    fclose($input);
                                    fclose($output);

                                    if (!$rowFound) {

                                        $error = 'Selected record could not be found.';

                                    } elseif (!copy($tempPath, $filePath)) {

                                        $error = 'Unable to delete selected record.';

                                    } else {

                                        $stmt = $pdo->prepare("
                                            UPDATE datasets
                                            SET file_size = ?,
                                                row_count = ?
                                            WHERE id = ? AND user_id = ?
                                        ");

                                        $stmt->execute([
                                            filesize($filePath),
                                            $remainingRows,
                                            $postDatasetId,
                                            $user['id']
                                        ]);

                                        unlink($tempPath);

                                        header(
                                            'Location: dataset_preview.php?' .
                                            http_build_query([
                                                'id' => $postDatasetId,
                                                'deleted' => 1
                                            ])
                                        );

                                        exit;
                                    }

                                    if (is_file($tempPath)) {
                                        unlink($tempPath);
                                    }
                                }
                            }
                        }
                    }
                }


                // ========================================
                // EDIT CELL VALUE
                // ========================================

                elseif ($action === 'edit_cell' || $action === '') {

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

                    $newValue = $_POST['new_value'] ?? '';

                    if (
                        $rowIndex === false ||
                        $rowIndex === null ||
                        $rowIndex < 0 ||
                        $columnIndex === false ||
                        $columnIndex === null ||
                        $columnIndex < 0 ||
                        !is_scalar($newValue)
                    ) {

                        $error = 'Invalid editing information.';

                    } else {

                        $input = fopen($filePath, 'r');

                        if (!$input) {

                            $error = 'Unable to read dataset.';

                        } else {

                            $header = fgetcsv($input, 0, ',', '"', '\\');

                            if (
                                $header === false ||
                                !isset($header[$columnIndex])
                            ) {

                                $error = 'Invalid column selected.';

                                fclose($input);

                            } else {

                                $tempPath = tempnam(
                                    __DIR__ . '/uploads/datasets',
                                    'csv_'
                                );

                                $output = $tempPath
                                    ? fopen($tempPath, 'w')
                                    : false;

                                if (!$output) {

                                    $error = 'Unable to prepare dataset changes.';

                                    fclose($input);

                                    if ($tempPath && is_file($tempPath)) {
                                        unlink($tempPath);
                                    }

                                } else {

                                    fputcsv($output, $header, ',', '"', '\\');

                                    $currentRow = 0;
                                    $rowFound = false;

                                    while (
                                        ($row = fgetcsv($input, 0, ',', '"', '\\')) !== false
                                    ) {

                                        $row = normalizeCsvRow(
                                            $row,
                                            count($header)
                                        );

                                        if ($currentRow === $rowIndex) {

                                            $row[$columnIndex] = (string)$newValue;

                                            $rowFound = true;
                                        }

                                        fputcsv(
                                            $output,
                                            $row,
                                            ',',
                                            '"',
                                            '\\'
                                        );

                                        $currentRow++;
                                    }

                                    fclose($input);
                                    fclose($output);

                                    if (!$rowFound) {

                                        $error = 'Selected record could not be found.';

                                    } elseif (!copy($tempPath, $filePath)) {

                                        $error = 'Unable to save dataset changes.';

                                    } else {

                                        $stmt = $pdo->prepare("
                                            UPDATE datasets
                                            SET file_size = ?,
                                                column_count = ?
                                            WHERE id = ? AND user_id = ?
                                        ");

                                        $stmt->execute([
                                            filesize($filePath),
                                            count($header),
                                            $postDatasetId,
                                            $user['id']
                                        ]);

                                        unlink($tempPath);

                                        $redirectParams = $_GET;
                                        $redirectParams['id'] = $postDatasetId;
                                        $redirectParams['updated'] = 1;

                                        header(
                                            'Location: dataset_preview.php?' .
                                            http_build_query($redirectParams)
                                        );

                                        exit;
                                    }

                                    if (is_file($tempPath)) {
                                        unlink($tempPath);
                                    }
                                }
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


// ========================================
// SUCCESS MESSAGE
// ========================================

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

    $removedCount = max(
        0,
        (int)$_GET['duplicates_removed']
    );

    if ($removedCount > 0) {

        $success = $removedCount .
            ' duplicate row(s) removed successfully!';

    } else {

        $success = 'No duplicate rows were found in this dataset.';
    }
}
// ========================================
// GET DATASET
// ========================================

if (!$datasetId || $datasetId < 1) {

    $error = 'Invalid dataset ID.';

} else {

    $dataset = getOwnedDataset(
        $pdo,
        $datasetId,
        $user['id']
    );

    if (!$dataset) {

        $error = 'Dataset not found or you do not have permission to access it.';

    } elseif (strtolower($dataset['file_type']) !== 'csv') {

        $error = 'Data preview is currently available for CSV files only.';

    } else {

        $storedFilename = basename($dataset['stored_filename']);

        $filePath = __DIR__ . '/uploads/datasets/' . $storedFilename;

        if (!is_file($filePath) || !is_readable($filePath)) {

            $error = 'Dataset file could not be found.';

        } else {

            $handle = fopen($filePath, 'r');

            if ($handle === false) {

                $error = 'Unable to read CSV file.';

            } else {

                $headers = fgetcsv($handle, 0, ',', '"', '\\');

                if ($headers === false) {

                    $error = 'CSV file is empty.';

                } else {

                    if (isset($headers[0])) {

                        $headers[0] = preg_replace(
                            '/^\xEF\xBB\xBF/',
                            '',
                            $headers[0]
                        );
                    }

                    $headers = array_map('trim', $headers);

                    $totalColumns = count($headers);


                    // ========================================
                    // VALIDATE SEARCH COLUMN
                    // ========================================

                    if (
                        $selectedColumn !== 'all' &&
                        (
                            !ctype_digit($selectedColumn) ||
                            (int)$selectedColumn >= $totalColumns
                        )
                    ) {

                        $selectedColumn = 'all';
                    }


                    // ========================================
                    // VALIDATE SORT COLUMN
                    // ========================================

                    if (
                        $sortColumn !== 'none' &&
                        (
                            !ctype_digit($sortColumn) ||
                            (int)$sortColumn >= $totalColumns
                        )
                    ) {

                        $sortColumn = 'none';
                    }


                    // ========================================
                    // SEARCH FUNCTION
                    // ========================================

                    $matchesSearch = function ($row) use (
                        $searchTerm,
                        $selectedColumn
                    ) {

                        if ($searchTerm === '') {
                            return true;
                        }

                        if ($selectedColumn === 'all') {

                            foreach ($row as $value) {

                                $position = function_exists('mb_stripos')
                                    ? mb_stripos((string)$value, $searchTerm)
                                    : stripos((string)$value, $searchTerm);

                                if ($position !== false) {
                                    return true;
                                }
                            }

                            return false;
                        }

                        $value = $row[(int)$selectedColumn] ?? '';

                        return function_exists('mb_stripos')
                            ? mb_stripos((string)$value, $searchTerm) !== false
                            : stripos((string)$value, $searchTerm) !== false;
                    };


                    // ========================================
                    // FIRST PASS: COUNT RECORDS
                    // ========================================

                    while (
                        ($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false
                    ) {

                        if (isEmptyCsvRow($row)) {
                            continue;
                        }

                        $totalRows++;

                        if ($matchesSearch($row)) {
                            $filteredRows++;
                        }
                    }

                    fclose($handle);


                    // ========================================
                    // PAGINATION
                    // ========================================

                    $totalPages = max(
                        1,
                        (int)ceil($filteredRows / $recordsPerPage)
                    );

                    $currentPage = min($currentPage, $totalPages);

                    $offset = ($currentPage - 1) * $recordsPerPage;


                    // ========================================
                    // SECOND PASS: GET ALL MATCHING RECORDS
                    // ========================================

                    $allPreviewRows = [];

                    $handle = fopen($filePath, 'r');

                    if ($handle !== false) {

                        fgetcsv($handle, 0, ',', '"', '\\');

                        $csvRowIndex = 0;

                        while (
                            ($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false
                        ) {

                            $currentCsvRowIndex = $csvRowIndex;

                            $csvRowIndex++;

                            if (
                                isEmptyCsvRow($row) ||
                                !$matchesSearch($row)
                            ) {
                                continue;
                            }

                            $allPreviewRows[] = [
                                'row_index' => $currentCsvRowIndex,
                                'values' => $row
                            ];
                        }

                        fclose($handle);
                    }


                    // ========================================
                    // SORT RECORDS
                    // ========================================

                    if ($sortColumn !== 'none') {

                        $columnIndex = (int)$sortColumn;

                        usort(
                            $allPreviewRows,
                            function ($a, $b) use (
                                $columnIndex,
                                $sortOrder
                            ) {

                                $valueA = trim(
                                    (string)($a['values'][$columnIndex] ?? '')
                                );

                                $valueB = trim(
                                    (string)($b['values'][$columnIndex] ?? '')
                                );


                                // Numeric sorting.

                                if (
                                    $valueA !== '' &&
                                    $valueB !== '' &&
                                    is_numeric($valueA) &&
                                    is_numeric($valueB)
                                ) {

                                    $comparison = (float)$valueA
                                        <=> (float)$valueB;

                                } else {

                                    // Text sorting.

                                    $comparison = strnatcasecmp(
                                        $valueA,
                                        $valueB
                                    );
                                }


                                // Keep original order for equal values.

                                if ($comparison === 0) {

                                    return $a['row_index']
                                        <=> $b['row_index'];
                                }


                                return $sortOrder === 'asc'
                                    ? $comparison
                                    : -$comparison;
                            }
                        );
                    }


                    // ========================================
                    // PAGINATION AFTER SORTING
                    // ========================================

                    $previewRows = array_slice(
                        $allPreviewRows,
                        $offset,
                        $recordsPerPage
                    );
                }
            }
        }
    }
}


// ========================================
// EDIT PERMISSION
// ========================================

$canEdit = (
    $dataset &&
    !empty($dataset['parent_dataset_id']) &&
    strtolower($dataset['file_type']) === 'csv'
);


// ========================================
// FIND DUPLICATE ROWS
// ========================================

if (
    isset($_GET['show_duplicates']) &&
    $_GET['show_duplicates'] == '1' &&
    $canEdit &&
    !$error
) {

    $duplicateHandle = fopen($filePath, 'r');

    if ($duplicateHandle !== false) {

        $duplicateHeaders = fgetcsv(
            $duplicateHandle,
            0,
            ',',
            '"',
            '\\'
        );

        if ($duplicateHeaders !== false) {

            $columnCount = count($duplicateHeaders);

            $seenRows = [];
            $csvRowNumber = 0;

            while (
                ($row = fgetcsv(
                    $duplicateHandle,
                    0,
                    ',',
                    '"',
                    '\\'
                )) !== false
            ) {

                $csvRowNumber++;

                $row = normalizeCsvRow(
                    $row,
                    $columnCount
                );

                if (isEmptyCsvRow($row)) {
                    continue;
                }

                $rowKey = serialize($row);

                if (isset($seenRows[$rowKey])) {

                    $duplicateRows[] = [
                        'row_number' => $csvRowNumber + 1,
                        'original_row' => $seenRows[$rowKey] + 1,
                        'values' => $row
                    ];

                } else {

                    $seenRows[$rowKey] = $csvRowNumber;
                }
            }
        }

        fclose($duplicateHandle);
    }
}


// ========================================
// PAGINATION URL
// ========================================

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
    margin: 5px 0;
}

.view-heading .eyebrow {
    color: #9f2457;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1.5px;
}

.view-heading .muted,
.muted {
    color: #8a7180;
}

.view-card {
    background: #fff;
    border: 1px solid #f0dce6;
    border-radius: 16px;
    padding: 25px;
    margin: 22px 0;
    box-shadow: 0 5px 18px rgba(118, 24, 63, 0.05);
}

.view-card h2 {
    color: #76183f;
    margin-top: 0;
}

.dataset-stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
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
    margin: 0 0 8px;
}

.stat-box h2 {
    color: #9f2457;
    font-size: 27px;
    margin: 0;
}

.stat-box span {
    color: #8a7180;
    font-size: 13px;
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
    font-weight: 700;
}

.dataset-table tr:hover {
    background: #fff8fb;
}

.back-btn,
.page-btn {
    display: inline-block;
    padding: 10px 18px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
}

.back-btn {
    background: #9f2457;
    color: white;
}

.back-btn:hover {
    background: #76183f;
}

.page-btn {
    border: 1px solid #f0dce6;
    color: #9f2457;
    margin: 3px;
}

.page-btn.active {
    background: #9f2457;
    color: white;
    border-color: #9f2457;
}

.view-alert {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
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

.pagination {
    margin-top: 22px;
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    align-items: center;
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
    color: #35212c;
}

.search-form input:focus,
.search-form select:focus,
.cell-edit-form input:focus,
.add-row-field input:focus {
    outline: none;
    border-color: #9f2457;
    box-shadow: 0 0 0 3px rgba(159, 36, 87, 0.1);
}

.search-btn,
.reset-btn {
    padding: 12px 20px;
    border-radius: 8px;
    border: none;
    text-decoration: none;
    font-weight: 600;
    cursor: pointer;
    font-size: 14px;
}

.search-btn {
    background: #9f2457;
    color: white;
}

.search-btn:hover {
    background: #76183f;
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

.cell-edit-form {
    display: flex;
    gap: 6px;
    min-width: 160px;
}

.cell-edit-form input {
    width: 100%;
    min-width: 90px;
    padding: 8px;
    border: 1px solid #e8cbd9;
    border-radius: 6px;
    font-size: 13px;
}

.cell-save-btn {
    padding: 7px 10px;
    background: #9f2457;
    color: white;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
}

.cell-save-btn:hover {
    background: #76183f;
}

.edit-notice {
    padding: 13px;
    background: #fff0f6;
    color: #76183f;
    border: 1px solid #f0dce6;
    border-radius: 8px;
    font-size: 13px;
    margin-top: 15px;
}

.readonly-notice {
    padding: 13px;
    background: #f8f4f6;
    color: #8a7180;
    border-radius: 8px;
    font-size: 13px;
    margin-top: 15px;
}

.add-row-card {
    background: #fff8fb;
    border: 1px solid #f0dce6;
    padding: 22px;
    border-radius: 12px;
    margin: 20px 0;
}

.add-row-card h3 {
    color: #76183f;
}

.add-row-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
    width: 100%;
    box-sizing: border-box;
    padding: 11px;
    border: 1px solid #e8cbd9;
    border-radius: 8px;
    font-size: 14px;
}

.delete-row-form {
    margin: 0;
}

.delete-row-btn {
    padding: 8px 12px;
    background: #c83d63;
    color: white;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
}

.delete-row-btn:hover {
    background: #a9274c;
}

.action-column {
    min-width: 90px;
}

.duplicate-card {
    background: #fff8fb;
    border: 1px solid #f0dce6;
    padding: 20px;
    border-radius: 12px;
    margin: 20px 0;
}

.duplicate-card h3 {
    margin-top: 0;
    color: #76183f;
}

.duplicate-card p {
    color: #8a7180;
    font-size: 14px;
}

.duplicate-btn {
    padding: 11px 18px;
    background: #9f2457;
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.duplicate-btn:hover {
    background: #76183f;
}

.duplicate-result {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid #f0dce6;
}

.duplicate-count {
    color: #c0392b;
    font-weight: 600;
}

.original-row {
    color: #287a45;
    font-weight: 600;
}

.duplicate-row {
    color: #c0392b;
    font-weight: 600;
}

.export-btn {
    display: inline-block;
    padding: 12px 20px;
    background: #9f2457;
    color: white;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    font-size: 14px;
    transition: 0.2s;
}

.export-btn:hover {
    background: #76183f;
}

@media (max-width: 650px) {
    .dataset-stats {
        grid-template-columns: 1fr;
    }

    .view-card {
        padding: 18px;
    }

    .view-heading h1 {
        font-size: 24px;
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

    .search-btn,
    .reset-btn {
        text-align: center;
    }
}
</style>


<section class="view-page">

    <div class="view-heading">

        <p class="eyebrow">DATA MANAGEMENT</p>

        <h1>View Dataset</h1>

        <p class="muted">
            View, search, explore and edit your dataset.
        </p>

    </div>


    <a href="data_upload.php" class="back-btn">
        ← Back to Upload Dataset
    </a>

    <br><br>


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
                <?= number_format($dataset['file_size'] / 1024, 2) ?>
                KB
            </p>

            <p>
                <strong>Uploaded At:</strong>
                <?= e($dataset['uploaded_at']) ?>
            </p>


            <div style="margin-top: 20px;">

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
                    You can edit individual cell values, add new records,
                    delete records and manage duplicate rows below.
                </div>

            <?php else: ?>

                <div class="readonly-notice">
                    <strong>Read-only dataset:</strong>
                    Create an Editable Copy in Data Preparation
                    before making changes.
                </div>

            <?php endif; ?>

        </div>


        <div class="view-card">

            <h2>Dataset Records</h2>

            <p class="muted">
                Showing <?= count($previewRows) ?>
                matching records on page <?= $currentPage ?>
                of <?= $totalPages ?>.
            </p>


            <!-- FIND AND PREVIEW DUPLICATE ROWS -->

            <?php if ($canEdit): ?>

                <div class="duplicate-card">

                    <h3>Find Duplicate Rows</h3>

                    <p>
                        Scan your dataset to identify duplicate records
                        before removing them. Vizzy compares all column
                        values and keeps the first occurrence.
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

                        <button
                            type="submit"
                            class="duplicate-btn"
                        >
                            Find Duplicate Rows
                        </button>

                    </form>


                    <?php if (isset($_GET['show_duplicates'])): ?>

                        <div class="duplicate-result">

                            <h3>Duplicate Scan Results</h3>

                            <?php if (count($duplicateRows) > 0): ?>

                                <p class="duplicate-count">
                                    <?= count($duplicateRows) ?>
                                    duplicate row(s) found.
                                </p>

                                <p>
                                    Review the records below before removing
                                    them. The original records will be kept.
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

                                                    <td class="duplicate-row">
                                                        <?= (int)$duplicate['row_number'] ?>
                                                    </td>

                                                    <td class="original-row">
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


                                <form
                                    method="POST"
                                    style="margin-top: 20px;"
                                    onsubmit="return confirm('Are you sure you want to remove <?= count($duplicateRows) ?> duplicate row(s)? The first occurrence of each record will be kept. This action cannot be undone.');"
                                >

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
                                    >
                                        Remove <?= count($duplicateRows) ?> Duplicate Row(s)
                                    </button>

                                </form>

                            <?php else: ?>

                                <p style="color: #287a45; font-weight: 600;">
                                    ✓ No duplicate rows found!
                                </p>

                                <p>
                                    Your dataset does not contain any
                                    duplicate records.
                                </p>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </div>


                <!-- ADD NEW ROW -->

                <div class="add-row-card">

                    <h3>+ Add New Row</h3>

                    <p class="muted">
                        Enter the values below to add a new record
                        to your dataset.
                    </p>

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

                        <button
                            type="submit"
                            class="search-btn"
                        >
                            + Add New Row
                        </button>

                    </form>

                </div>

            <?php endif; ?>


            <!-- SEARCH AND FILTER -->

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

                    <option
                        value="all"
                        <?= $selectedColumn === 'all' ? 'selected' : '' ?>
                    >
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


            <!-- SORT AND ARRANGE DATA -->

            <div class="add-row-card">

                <h3>⇅ Sort & Arrange Data</h3>

                <p class="muted">
                    Arrange your dataset by selecting a column
                    and choosing the sorting order.
                </p>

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

                        <option
                            value="none"
                            <?= $sortColumn === 'none' ? 'selected' : '' ?>
                        >
                            Original Order
                        </option>

                        <?php foreach ($headers as $index => $header): ?>

                            <option
                                value="<?= (int)$index ?>"
                                <?= $sortColumn === (string)$index ? 'selected' : '' ?>
                            >
                                <?= e($header) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>


                    <select name="sort_order">

                        <option
                            value="asc"
                            <?= $sortOrder === 'asc' ? 'selected' : '' ?>
                        >
                            A–Z / Smallest to Largest
                        </option>

                        <option
                            value="desc"
                            <?= $sortOrder === 'desc' ? 'selected' : '' ?>
                        >
                            Z–A / Largest to Smallest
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


                <?php if ($sortColumn !== 'none'): ?>

                    <p class="search-info">

                        Currently sorting by:
                        <strong>
                            <?= e($headers[(int)$sortColumn] ?? '') ?>
                        </strong>

                        (<?= $sortOrder === 'asc'
                            ? 'Ascending'
                            : 'Descending' ?>)

                    </p>

                <?php endif; ?>

            </div>


            <!-- DATASET TABLE -->

            <?php if (count($previewRows) > 0): ?>

                <div class="table-wrapper">

                    <table class="dataset-table">

                        <thead>

                            <tr>

                                <?php foreach ($headers as $header): ?>

                                    <th><?= e($header) ?></th>

                                <?php endforeach; ?>

                                <?php if ($canEdit): ?>

                                    <th class="action-column">
                                        Action
                                    </th>

                                <?php endif; ?>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($previewRows as $record): ?>

                                <tr>

                                    <?php foreach ($headers as $index => $header): ?>

                                        <td>

                                            <?php if ($canEdit): ?>

                                                <form
                                                    method="POST"
                                                    class="cell-edit-form"
                                                >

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

                                                    <button
                                                        type="submit"
                                                        class="cell-save-btn"
                                                    >
                                                        Save
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                <?= e($record['values'][$index] ?? '') ?>

                                            <?php endif; ?>

                                        </td>

                                    <?php endforeach; ?>


                                    <!-- DELETE ROW BUTTON -->

                                    <?php if ($canEdit): ?>

                                        <td>

                                            <form
                                                method="POST"
                                                class="delete-row-form"
                                                onsubmit="return confirm('Are you sure you want to delete this record? This action cannot be undone.');"
                                            >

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

                        <?php if ($currentPage > 1): ?>

                            <a
                                class="page-btn"
                                href="?<?= e(http_build_query(array_merge(
                                    $paginationParams,
                                    ['page' => $currentPage - 1]
                                ))) ?>"
                            >
                                Previous
                            </a>

                        <?php endif; ?>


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


                        <?php if ($currentPage < $totalPages): ?>

                            <a
                                class="page-btn"
                                href="?<?= e(http_build_query(array_merge(
                                    $paginationParams,
                                    ['page' => $currentPage + 1]
                                ))) ?>"
                            >
                                Next
                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>


            <?php else: ?>

                <p>No matching records found. Try another search.</p>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</section>


<?php require 'data_management_footer.php'; ?>