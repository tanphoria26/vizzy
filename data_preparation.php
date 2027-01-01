
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'Data Preparation';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';
    $datasetId = filter_input(INPUT_POST, 'dataset_id', FILTER_VALIDATE_INT);

    if (!$datasetId || $datasetId < 1) {
        $error = 'Invalid dataset ID.';
    } else {
        $stmt = $pdo->prepare("
            SELECT *
            FROM datasets
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$datasetId, $user['id']]);
        $dataset = $stmt->fetch();

        if (!$dataset) {
            $error = 'Dataset not found.';

        } elseif ($action === 'copy') {

            if (strtolower($dataset['file_type']) !== 'csv') {
                $error = 'Only CSV datasets can be copied currently.';
            } else {
                $sourceFilename = basename($dataset['stored_filename']);
                $sourcePath = __DIR__ . '/uploads/datasets/' . $sourceFilename;

                if (!is_file($sourcePath) || !is_readable($sourcePath)) {
                    $error = 'Original dataset file could not be found.';
                } else {
                    $newStoredFilename = bin2hex(random_bytes(16)) . '.csv';
                    $newFilePath = __DIR__ . '/uploads/datasets/' . $newStoredFilename;

                    $copyName = $dataset['dataset_name'] . ' (Copy)';

                    if (strlen($copyName) > 255) {
                        $copyName = substr($dataset['dataset_name'], 0, 247) . ' (Copy)';
                    }

                    try {
                        if (!copy($sourcePath, $newFilePath)) {
                            throw new RuntimeException('Unable to create dataset copy.');
                        }

                        $fileSize = filesize($newFilePath);

                        $stmt = $pdo->prepare("
                            INSERT INTO datasets (
                                user_id,
                                file_name,
                                dataset_name,
                                original_filename,
                                stored_filename,
                                file_path,
                                file_type,
                                file_size,
                                row_count,
                                column_count,
                                parent_dataset_id
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $user['id'],
                            $copyName,
                            $copyName,
                            $dataset['original_filename'],
                            $newStoredFilename,
                            'uploads/datasets/' . $newStoredFilename,
                            'csv',
                            $fileSize,
                            $dataset['row_count'],
                            $dataset['column_count'],
                            $dataset['parent_dataset_id'] ?? $dataset['id']
                        ]);

                        header('Location: data_preparation.php?copied=1');
                        exit;

                    } catch (Throwable $e) {
                        if (is_file($newFilePath)) {
                            unlink($newFilePath);
                        }

                        $error = 'Unable to create dataset copy. Please try again.';
                    }
                }
            }

        } elseif ($action === 'rename') {

            $newName = trim($_POST['new_name'] ?? '');

            if ($newName === '' || strlen($newName) > 255) {
                $error = 'Dataset name must be between 1 and 255 characters.';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE datasets
                    SET dataset_name = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $newName,
                    $datasetId,
                    $user['id']
                ]);

                header('Location: data_preparation.php?renamed=1');
                exit;
            }

        } elseif (in_array($action, [
            'rename_column',
            'add_column',
            'delete_column'
        ], true)) {

            if (empty($dataset['parent_dataset_id'])) {
                $error = 'Original datasets cannot be edited.';
            } elseif (strtolower($dataset['file_type']) !== 'csv') {
                $error = 'Only CSV datasets can be edited.';
            } else {
                $storedFilename = basename($dataset['stored_filename']);
                $filePath = __DIR__ . '/uploads/datasets/' . $storedFilename;

                if (!is_file($filePath) || !is_readable($filePath)) {
                    $error = 'Dataset file could not be found.';
                } else {
                    $input = fopen($filePath, 'r');

                    if (!$input) {
                        $error = 'Unable to read dataset.';
                    } else {
                        $header = fgetcsv($input, 0, ',', '"', '\\');

                        if ($header === false || count($header) === 0) {
                            $error = 'Dataset header could not be found.';
                            fclose($input);
                        } else {
                            if (isset($header[0])) {
                                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
                            }

                            $oldColumnCount = count($header);

                            if ($action === 'rename_column') {
                                $columnIndex = filter_input(
                                    INPUT_POST,
                                    'column_index',
                                    FILTER_VALIDATE_INT
                                );

                                $newColumnName = trim($_POST['new_column_name'] ?? '');

                                if (
                                    $columnIndex === false ||
                                    $columnIndex === null ||
                                    $columnIndex < 0 ||
                                    !isset($header[$columnIndex])
                                ) {
                                    $error = 'Invalid column selected.';
                                } elseif (
                                    $newColumnName === '' ||
                                    strlen($newColumnName) > 255
                                ) {
                                    $error = 'Column name must be between 1 and 255 characters.';
                                } else {
                                    $duplicate = false;

                                    foreach ($header as $index => $column) {
                                        if (
                                            $index !== $columnIndex &&
                                            strcasecmp(trim((string)$column), $newColumnName) === 0
                                        ) {
                                            $duplicate = true;
                                            break;
                                        }
                                    }

                                    if ($duplicate) {
                                        $error = 'A column with this name already exists.';
                                    } else {
                                        $header[$columnIndex] = $newColumnName;
                                    }
                                }

                            } elseif ($action === 'add_column') {
                                $newColumnName = trim($_POST['new_column_name'] ?? '');

                                if (
                                    $newColumnName === '' ||
                                    strlen($newColumnName) > 255
                                ) {
                                    $error = 'Column name must be between 1 and 255 characters.';
                                } else {
                                    $duplicate = false;

                                    foreach ($header as $column) {
                                        if (strcasecmp(trim((string)$column), $newColumnName) === 0) {
                                            $duplicate = true;
                                            break;
                                        }
                                    }

                                    if ($duplicate) {
                                        $error = 'A column with this name already exists.';
                                    } else {
                                        $header[] = $newColumnName;
                                    }
                                }

                            } elseif ($action === 'delete_column') {
                                $columnIndex = filter_input(
                                    INPUT_POST,
                                    'column_index',
                                    FILTER_VALIDATE_INT
                                );

                                if (
                                    $columnIndex === false ||
                                    $columnIndex === null ||
                                    $columnIndex < 0 ||
                                    !isset($header[$columnIndex])
                                ) {
                                    $error = 'Invalid column selected.';
                                } elseif (count($header) <= 1) {
                                    $error = 'You cannot delete the last remaining column.';
                                } else {
                                    array_splice($header, $columnIndex, 1);
                                }
                            }

                            if ($error === '') {
                                $tempPath = tempnam(__DIR__ . '/uploads/datasets', 'csv_');
                                $output = $tempPath ? fopen($tempPath, 'w') : false;

                                if (!$output) {
                                    $error = 'Unable to prepare updated dataset.';
                                } else {
                                    fputcsv($output, $header, ',', '"', '\\');

                                    while (($row = fgetcsv($input, 0, ',', '"', '\\')) !== false) {
                                        if ($action === 'add_column') {
                                            $row = array_slice($row, 0, $oldColumnCount);

                                            while (count($row) < $oldColumnCount) {
                                                $row[] = '';
                                            }

                                            $row[] = '';

                                        } elseif ($action === 'delete_column') {
                                            $row = array_slice($row, 0, $oldColumnCount);

                                            while (count($row) < $oldColumnCount) {
                                                $row[] = '';
                                            }

                                            array_splice($row, $columnIndex, 1);

                                        } else {
                                            $row = array_slice($row, 0, $oldColumnCount);

                                            while (count($row) < $oldColumnCount) {
                                                $row[] = '';
                                            }
                                        }

                                        fputcsv($output, $row, ',', '"', '\\');
                                    }

                                    fclose($output);

                                    if (!copy($tempPath, $filePath)) {
                                        $error = 'Unable to save dataset changes.';
                                    } else {
                                        $newFileSize = filesize($filePath);
                                        $newColumnCount = count($header);

                                        $stmt = $pdo->prepare("
                                            UPDATE datasets
                                            SET file_size = ?, column_count = ?
                                            WHERE id = ? AND user_id = ?
                                        ");

                                        $stmt->execute([
                                            $newFileSize,
                                            $newColumnCount,
                                            $datasetId,
                                            $user['id']
                                        ]);

                                        if ($action === 'add_column') {
                                            $successRedirect = 'column_added=1';
                                        } elseif ($action === 'delete_column') {
                                            $successRedirect = 'column_deleted=1';
                                        } else {
                                            $successRedirect = 'column_renamed=1';
                                        }

                                        if (is_file($tempPath)) {
                                            unlink($tempPath);
                                        }

                                        header(
                                            'Location: data_preparation.php?edit=' .
                                            (int)$datasetId . '&' . $successRedirect
                                        );
                                        exit;
                                    }

                                    if (is_file($tempPath)) {
                                        unlink($tempPath);
                                    }
                                }
                            }

                            fclose($input);
                        }
                    }
                }
            }
        }
    }
}

/* SUCCESS MESSAGES */

if (isset($_GET['copied'])) {
    $success = 'Editable copy created successfully!';
}

if (isset($_GET['renamed'])) {
    $success = 'Dataset name updated successfully!';
}

if (isset($_GET['column_renamed'])) {
    $success = 'Column name updated successfully!';
}

if (isset($_GET['column_added'])) {
    $success = 'New column added successfully!';
}

if (isset($_GET['column_deleted'])) {
    $success = 'Column deleted successfully!';
}

/* GET ALL USER DATASETS */

$stmt = $pdo->prepare("
    SELECT *
    FROM datasets
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([$user['id']]);
$datasets = $stmt->fetchAll();

/* GET SELECTED EDITABLE COPY HEADERS */

$selectedDataset = null;
$selectedHeaders = [];

$editDatasetId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);

if ($editDatasetId && $editDatasetId > 0) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM datasets
        WHERE id = ?
        AND user_id = ?
        AND parent_dataset_id IS NOT NULL
        AND file_type = 'csv'
        LIMIT 1
    ");

    $stmt->execute([$editDatasetId, $user['id']]);
    $selectedDataset = $stmt->fetch();

    if ($selectedDataset) {
        $filename = basename($selectedDataset['stored_filename']);
        $filePath = __DIR__ . '/uploads/datasets/' . $filename;

        if (is_file($filePath) && is_readable($filePath)) {
            $handle = fopen($filePath, 'r');

            if ($handle) {
                $selectedHeaders = fgetcsv($handle, 0, ',', '"', '\\') ?: [];

                if (isset($selectedHeaders[0])) {
                    $selectedHeaders[0] = preg_replace('/^\xEF\xBB\xBF/', '', $selectedHeaders[0]);
                }

                fclose($handle);
            }
        }
    }
}

require 'data_management_header.php';
?>

<style>
.prep-page {
    max-width: 1150px;
    margin: 30px auto;
    padding: 0 18px 35px;
}

.prep-heading {
    margin-bottom: 28px;
}

.prep-heading h1 {
    font-size: 30px;
    margin: 8px 0;
    color: #35212c;
    font-weight: 800;
}

.prep-heading .muted {
    color: #8a7180;
    line-height: 1.7;
}

.prep-card {
    background: #fff;
    border: 1px solid #f0dce6;
    border-radius: 20px;
    padding: 26px;
    margin-bottom: 22px;
    box-shadow: 0 10px 30px rgba(126,35,75,.05);
}

.prep-card h2 {
    margin-top: 0;
    color: #9f2457;
    font-size: 20px;
}

.prep-card h3 {
    color: #9f2457;
}

.prep-description {
    color: #8a7180;
    font-size: 14px;
    line-height: 1.7;
}

.prep-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.prep-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

.prep-table th,
.prep-table td {
    padding: 16px 14px;
    text-align: left;
    border-bottom: 1px solid #f0dce6;
    font-size: 14px;
    vertical-align: middle;
}

.prep-table th {
    background: #fff0f6;
    color: #9f2457;
    font-weight: 700;
    white-space: nowrap;
}

.prep-table tbody tr:hover {
    background: #fffafd;
}

.prep-table td strong {
    color: #35212c;
    overflow-wrap: anywhere;
}

.prep-table td small {
    display: inline-block;
    margin-top: 5px;
    color: #8a7180;
}

.prep-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 15px;
    border: none;
    border-radius: 9px;
    background: #9f2457;
    color: white;
    text-decoration: none;
    font-weight: 700;
    cursor: pointer;
    font-size: 13px;
    transition: .2s ease;
    white-space: nowrap;
}

.prep-btn:hover {
    background: #76183f;
    transform: translateY(-1px);
    color: white;
}

.prep-btn.secondary {
    background: #fff0f6;
    color: #9f2457;
    border: 1px solid #f0dce6;
}

.prep-btn.secondary:hover {
    background: #fbdce9;
}

.prep-btn.danger {
    background: #d94b70;
    color: white;
}

.prep-btn.danger:hover {
    background: #b83258;
}

.prep-alert {
    padding: 14px 16px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 14px;
}

.prep-alert.success {
    background: #fff0f6;
    color: #8a2450;
    border: 1px solid #f0dce6;
}

.prep-alert.error {
    background: #fff0f2;
    color: #a12c4c;
    border: 1px solid #f3cbd7;
}

.prep-form {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 10px;
}

.prep-form input,
.column-item input,
.add-column-form input {
    padding: 10px 12px;
    border: 1px solid #e9cfdb;
    border-radius: 9px;
    font: inherit;
    outline: none;
    min-width: 0;
}

.prep-form input:focus,
.column-item input:focus,
.add-column-form input:focus {
    border-color: #ed86b0;
    box-shadow: 0 0 0 3px rgba(237,134,176,.15);
}

.prep-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.prep-empty {
    text-align: center;
    padding: 35px;
    color: #8a7180;
}

.dataset-type {
    display: inline-flex;
    padding: 5px 10px;
    border-radius: 20px;
    background: #fff0f6;
    color: #9f2457;
    font-size: 11px;
    font-weight: 700;
    margin-top: 6px;
}

.dataset-format {
    display: inline-flex;
    padding: 5px 10px;
    background: #fff8fb;
    color: #76183f;
    border: 1px solid #f0dce6;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 700;
}

.dataset-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}

.dataset-manage {
    margin-top: 12px;
}

.dataset-manage details {
    border-top: 1px solid #f0dce6;
    padding-top: 12px;
    margin-top: 12px;
}

.dataset-manage summary {
    cursor: pointer;
    color: #9f2457;
    font-size: 13px;
    font-weight: 700;
}

.column-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.column-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    padding: 16px;
    border: 1px solid #f0dce6;
    border-radius: 12px;
    background: #fffafd;
}

.column-item strong {
    color: #35212c;
    overflow-wrap: anywhere;
}

.column-item small {
    color: #8a7180;
}

.column-item form {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.column-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.add-column-form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 15px;
}

.add-column-form input {
    flex: 1;
    min-width: 200px;
}

.prep-info {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 17px;
    border-radius: 13px;
    background: #fff8fb;
    border: 1px solid #f0dce6;
}

.prep-info-icon {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: #fff0f6;
    color: #9f2457;
    font-weight: 800;
}

.prep-info p {
    margin: 0;
    color: #8a7180;
    font-size: 14px;
    line-height: 1.7;
}

@media (max-width: 650px) {
    .prep-card {
        padding: 18px;
    }

    .prep-heading h1 {
        font-size: 25px;
    }

    .column-item {
        align-items: flex-start;
    }

    .column-actions {
        width: 100%;
    }
}
</style>

<section class="prep-page">

    <div class="prep-heading">
        <p class="eyebrow">DATA MANAGEMENT</p>
        <h1>Data Preparation</h1>
        <p class="muted">
            Organise, manage and prepare your uploaded datasets before
            performing data cleaning and business analytics.
        </p>
    </div>

    <?php if ($success): ?>
        <div class="prep-alert success">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="prep-alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <div class="prep-card">
        <h2>About Data Preparation</h2>

        <div class="prep-info">
            <div class="prep-info-icon">i</div>

            <p>
                Manage your uploaded datasets by creating editable copies
                and organising dataset information. You can rename datasets
                and manage columns before proceeding with data cleaning.
                Your original dataset will remain unchanged when creating
                an editable copy.
            </p>
        </div>
    </div>

    <div class="prep-card">
        <h2>Your Datasets</h2>

        <p class="prep-description">
            Select a dataset to clean, create an editable copy, rename
            your dataset or manage its columns.
        </p>

        <?php if (count($datasets) > 0): ?>

            <div class="prep-table-wrapper">
                <table class="prep-table">
                    <thead>
                        <tr>
                            <th>Dataset Name</th>
                            <th>Format</th>
                            <th>Uploaded At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($datasets as $item): ?>

                            <?php
                            $datasetFormat = strtolower(
                                $item['file_type']
                                ?: pathinfo(
                                    $item['file_name'] ?? '',
                                    PATHINFO_EXTENSION
                                )
                            );

                            $isEditableCopy = !empty($item['parent_dataset_id']);
                            ?>

                            <tr>
                                <td>
                                    <strong>
                                        <?= e(
                                            $item['dataset_name']
                                            ?: pathinfo(
                                                $item['file_name'] ?? 'Untitled Dataset',
                                                PATHINFO_FILENAME
                                            )
                                        ) ?>
                                    </strong>

                                    <br>

                                    <?php if ($isEditableCopy): ?>
                                        <span class="dataset-type">
                                            Editable Copy
                                        </span>
                                    <?php else: ?>
                                        <span class="dataset-type">
                                            Original Dataset
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="dataset-format">
                                        <?= strtoupper(e($datasetFormat)) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e($item['created_at']) ?>
                                </td>

                                <td>
                                    <div class="dataset-actions">

                                        <a
                                            href="dataset_preview.php?id=<?= (int)$item['id'] ?>"
                                            class="prep-btn secondary"
                                        >
                                            Data Cleaning
                                        </a>

                                        <?php if ($datasetFormat === 'csv'): ?>

                                            <form method="POST">
                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e(csrf_token()) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="copy"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="dataset_id"
                                                    value="<?= (int)$item['id'] ?>"
                                                >

                                                <button type="submit" class="prep-btn">
                                                    Create Copy
                                                </button>
                                            </form>

                                        <?php endif; ?>

                                    </div>

                                    <div class="dataset-manage">

                                        <details>
                                            <summary>
                                                Rename Dataset
                                            </summary>

                                            <form method="POST" class="prep-form">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e(csrf_token()) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="rename"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="dataset_id"
                                                    value="<?= (int)$item['id'] ?>"
                                                >

                                                <input
                                                    type="text"
                                                    name="new_name"
                                                    value="<?= e($item['dataset_name']) ?>"
                                                    maxlength="255"
                                                    required
                                                >

                                                <button type="submit" class="prep-btn">
                                                    Save
                                                </button>

                                            </form>
                                        </details>

                                        <?php if (
                                            $isEditableCopy &&
                                            $datasetFormat === 'csv'
                                        ): ?>

                                            <div style="margin-top:12px;">
                                                <a
                                                    href="data_preparation.php?edit=<?= (int)$item['id'] ?>"
                                                    class="prep-btn secondary"
                                                >
                                                    Manage Columns
                                                </a>
                                            </div>

                                        <?php endif; ?>

                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="prep-empty">
                <p>No datasets uploaded yet.</p>

                <a href="data_upload.php" class="prep-btn">
                    Upload Dataset
                </a>
            </div>

        <?php endif; ?>
    </div>

    <?php if ($selectedDataset): ?>

        <div class="prep-card">

            <h2>Manage Columns</h2>

            <p class="prep-description">
                Editable Dataset:
                <strong><?= e($selectedDataset['dataset_name']) ?></strong>
            </p>

            <p class="prep-description">
                Rename existing columns, add new columns or delete
                unwanted columns. Your original dataset will remain unchanged.
            </p>

            <h3 style="margin-top:25px;">
                Add New Column
            </h3>

            <form method="POST" class="add-column-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="add_column"
                >

                <input
                    type="hidden"
                    name="dataset_id"
                    value="<?= (int)$selectedDataset['id'] ?>"
                >

                <input
                    type="text"
                    name="new_column_name"
                    placeholder="Enter new column name"
                    maxlength="255"
                    required
                >

                <button type="submit" class="prep-btn">
                    + Add Column
                </button>

            </form>

            <p class="prep-description">
                New columns will be added at the end of the dataset.
                Existing rows will have empty values in the new column.
            </p>

            <hr style="border:none;border-top:1px solid #f0dce6;margin:25px 0;">

            <h3>Existing Columns</h3>

            <?php if (count($selectedHeaders) > 0): ?>

                <div class="column-list">

                    <?php foreach ($selectedHeaders as $index => $header): ?>

                        <div class="column-item">

                            <div>
                                <strong><?= e($header) ?></strong>
                                <br>
                                <small>Column <?= $index + 1 ?></small>
                            </div>

                            <div class="column-actions">

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="rename_column"
                                    >

                                    <input
                                        type="hidden"
                                        name="dataset_id"
                                        value="<?= (int)$selectedDataset['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="column_index"
                                        value="<?= (int)$index ?>"
                                    >

                                    <input
                                        type="text"
                                        name="new_column_name"
                                        placeholder="New column name"
                                        maxlength="255"
                                        required
                                    >

                                    <button type="submit" class="prep-btn">
                                        Rename
                                    </button>

                                </form>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Are you sure you want to delete this column? This action cannot be undone.');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete_column"
                                    >

                                    <input
                                        type="hidden"
                                        name="dataset_id"
                                        value="<?= (int)$selectedDataset['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="column_index"
                                        value="<?= (int)$index ?>"
                                    >

                                    <button type="submit" class="prep-btn danger">
                                        Delete
                                    </button>

                                </form>

                            </div>
                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <p class="prep-description">
                    No columns found in this dataset.
                </p>

            <?php endif; ?>

            <br>

            <a href="data_preparation.php" class="prep-btn secondary">
                ← Back to Datasets
            </a>

        </div>

    <?php endif; ?>

    <a href="data_upload.php" class="prep-btn secondary">
        ← Back to Upload Dataset
    </a>

</section>

<?php require 'data_management_footer.php'; ?>
