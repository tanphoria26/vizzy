
<?php
require_once __DIR__ . '/config.php';

$user = require_login($pdo);

$pageTitle = 'Upload Dataset';

$success = '';
$error = '';
$previewData = null;

$allowedExtensions = ['csv', 'xlsx', 'xls'];
$maxFileSize = 10 * 1024 * 1024;

/*
|--------------------------------------------------------------------------
| CSV READER
|--------------------------------------------------------------------------
*/

function readCsvDataset($filePath)
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        return null;
    }

    $handle = fopen($filePath, 'r');

    if ($handle === false) {
        return null;
    }

    $headers = fgetcsv($handle);

    if ($headers === false) {
        fclose($handle);
        return null;
    }

    if (isset($headers[0])) {
        $headers[0] = preg_replace(
            '/^\xEF\xBB\xBF/',
            '',
            (string) $headers[0]
        );
    }

    $headers = array_map(
        static fn($value) => trim((string) $value),
        $headers
    );

    $rows = [];
    $previewRows = [];

    while (($row = fgetcsv($handle)) !== false) {

        if (count(array_filter(
            $row,
            static fn($value) => trim((string) $value) !== ''
        )) === 0) {
            continue;
        }

        $row = array_slice(
            array_pad($row, count($headers), ''),
            0,
            count($headers)
        );

        $rows[] = $row;

        if (count($previewRows) < 5) {
            $previewRows[] = $row;
        }
    }

    fclose($handle);

    return [
        'headers' => $headers,
        'rows' => $rows,
        'preview_rows' => $previewRows,
        'total_rows' => count($rows),
        'total_columns' => count($headers)
    ];
}

/*
|--------------------------------------------------------------------------
| FILE MIME VALIDATION
|--------------------------------------------------------------------------
*/

function isAllowedDatasetMime($temporaryPath, $extension)
{
    if (!class_exists('finfo')) {
        return true;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($temporaryPath);

    $allowedMimeTypes = [
        'csv' => [
            'text/plain',
            'text/csv',
            'application/csv',
            'application/vnd.ms-excel',
            'application/octet-stream'
        ],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/octet-stream'
        ],
        'xls' => [
            'application/vnd.ms-excel',
            'application/octet-stream'
        ]
    ];

    return in_array(
        $mimeType,
        $allowedMimeTypes[$extension] ?? [],
        true
    );
}

/*
|--------------------------------------------------------------------------
| HANDLE DATASET DELETE
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_dataset_id'])
) {
    try {

        verify_csrf();

        $deleteId = filter_input(
            INPUT_POST,
            'delete_dataset_id',
            FILTER_VALIDATE_INT
        );

        if (!$deleteId) {
            throw new RuntimeException('Invalid dataset selected.');
        }

        // Check dataset ownership.

        $stmt = $pdo->prepare("
            SELECT *
            FROM datasets
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$deleteId, $user['id']]);

        $datasetToDelete = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$datasetToDelete) {
            throw new RuntimeException(
                'Dataset not found or access denied.'
            );
        }

        // Check dashboard references.

        $stmt = $pdo->prepare("
            SELECT dashboard_config
            FROM dashboards
            WHERE user_id = ?
              AND deleted_at IS NULL
        ");

        $stmt->execute([$user['id']]);

        $usedByDashboard = false;

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $configJson) {

            $config = json_decode($configJson ?? '', true);

            if (
                is_array($config) &&
                isset($config['dataset_id']) &&
                (int) $config['dataset_id'] === $deleteId
            ) {
                $usedByDashboard = true;
                break;
            }
        }

        if (!empty($datasetToDelete['dashboard_id'])) {
            $usedByDashboard = true;
        }

        // Check child datasets.

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM datasets
            WHERE parent_dataset_id = ?
        ");

        $stmt->execute([$deleteId]);

        $hasChildDatasets = (int) $stmt->fetchColumn() > 0;

        if ($hasChildDatasets) {
            throw new RuntimeException(
                'This dataset is linked to other datasets and cannot be deleted yet.'
            );
        }

        if ($usedByDashboard) {
            throw new RuntimeException(
                'This dataset is still used by a dashboard. Please remove or update that dashboard first.'
            );
        }

        // Delete database record.

        $stmt = $pdo->prepare("
            DELETE FROM datasets
            WHERE id = ? AND user_id = ?
        ");

        $stmt->execute([$deleteId, $user['id']]);

        // Delete physical file safely.

        $uploadDirectory = realpath(
            __DIR__ . '/uploads/datasets'
        );

        if (
            $uploadDirectory &&
            !empty($datasetToDelete['file_path'])
        ) {

            $filePath = realpath(
                __DIR__ . '/' . $datasetToDelete['file_path']
            );

            if (
                $filePath &&
                is_file($filePath) &&
                strpos(
                    $filePath,
                    $uploadDirectory . DIRECTORY_SEPARATOR
                ) === 0
            ) {
                unlink($filePath);
            }
        }

        $success = 'Dataset deleted successfully!';

    } catch (Throwable $e) {

        $error = $e->getMessage();

    }
}

/*
|--------------------------------------------------------------------------
| HANDLE DATASET UPLOAD
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_FILES['dataset_file'])
) {

    $destination = null;

    try {

        verify_csrf();

        $file = $_FILES['dataset_file'];

        if (
            !isset($file) ||
            $file['error'] === UPLOAD_ERR_NO_FILE
        ) {
            throw new RuntimeException(
                'Please select a dataset file.'
            );
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(
                'File upload failed. Please try again.'
            );
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException(
                'Invalid uploaded file.'
            );
        }

        if ($file['size'] > $maxFileSize) {
            throw new RuntimeException(
                'File size must not exceed 10 MB.'
            );
        }

        $originalName = basename(
            str_replace('\\', '/', $file['name'])
        );

        $extension = strtolower(
            pathinfo($originalName, PATHINFO_EXTENSION)
        );

        if (!in_array($extension, $allowedExtensions, true)) {
            throw new RuntimeException(
                'Only CSV, XLSX and XLS files are supported.'
            );
        }

        if (!isAllowedDatasetMime($file['tmp_name'], $extension)) {
            throw new RuntimeException(
                'The uploaded file type does not match its extension.'
            );
        }

        $datasetName = trim(
            $_POST['dataset_name'] ?? ''
        );

        if ($datasetName === '') {
            $datasetName = pathinfo(
                $originalName,
                PATHINFO_FILENAME
            );
        }

        if (strlen($datasetName) > 255) {
            throw new RuntimeException(
                'Dataset name must not exceed 255 characters.'
            );
        }

        // Create upload directory.

        $uploadDirectory = __DIR__ . '/uploads/datasets/';

        if (!is_dir($uploadDirectory)) {

            if (
                !mkdir($uploadDirectory, 0755, true) &&
                !is_dir($uploadDirectory)
            ) {
                throw new RuntimeException(
                    'Unable to create upload directory.'
                );
            }
        }

        if (!is_writable($uploadDirectory)) {
            throw new RuntimeException(
                'Upload directory is not writable.'
            );
        }

        // Generate unique filename.

        $storedFilename = bin2hex(random_bytes(16)) . '.' . $extension;

        $destination = $uploadDirectory . $storedFilename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException(
                'Unable to save uploaded file.'
            );
        }

        $relativePath = 'uploads/datasets/' . $storedFilename;

        $sourceType = ($extension === 'csv')
            ? 'csv'
            : 'excel';

        $rowCount = 0;
        $columnCount = 0;
        $headers = [];
        $allRows = [];

        // Process CSV files.

        if ($extension === 'csv') {

            $csvData = readCsvDataset($destination);

            if ($csvData === null) {
                throw new RuntimeException(
                    'Unable to read the CSV file. Please check your file.'
                );
            }

            $rowCount = $csvData['total_rows'];
            $columnCount = $csvData['total_columns'];

            $headers = $csvData['headers'];
            $allRows = $csvData['rows'];

            $previewData = [
                'headers' => $headers,
                'rows' => $csvData['preview_rows'],
                'total_rows' => $rowCount,
                'total_columns' => $columnCount
            ];
        }

        // Store dataset information.

        $datasetContent = [
            'dataset_name' => $datasetName,
            'original_filename' => $originalName,
            'stored_filename' => $storedFilename,
            'file_path' => $relativePath,
            'file_type' => $extension,
            'file_size' => (int) $file['size'],
            'headers' => $headers,
            'rows' => $allRows
        ];

        $contentJson = json_encode(
            $datasetContent,
            JSON_UNESCAPED_UNICODE |
            JSON_INVALID_UTF8_SUBSTITUTE
        );

        if ($contentJson === false) {
            throw new RuntimeException(
                'Unable to process dataset information.'
            );
        }

        // Save dataset into database.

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
                source_type,
                content_json
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $user['id'],
            $originalName,
            $datasetName,
            $originalName,
            $storedFilename,
            $relativePath,
            $extension,
            (int) $file['size'],
            $rowCount,
            $columnCount,
            $sourceType,
            $contentJson
        ]);

        $success = 'Dataset uploaded successfully!';

    } catch (Throwable $e) {

        if ($destination && is_file($destination)) {
            unlink($destination);
        }

        $error = $e->getMessage();

    }
}

/*
|--------------------------------------------------------------------------
| GET USER DATASETS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM datasets
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([$user['id']]);

$datasets = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($datasets as &$dataset) {

    $dataset['content_data'] = [];

    if (!empty($dataset['content_json'])) {

        $decoded = json_decode(
            $dataset['content_json'],
            true
        );

        if (is_array($decoded)) {
            $dataset['content_data'] = $decoded;
        }
    }
}

unset($dataset);

/*
|--------------------------------------------------------------------------
| STANDARD VIZZY HEADER
|--------------------------------------------------------------------------
*/

require __DIR__ . '/partials_header.php';
?>

<style>

/* UPLOAD PAGE */

.upload-page {
    max-width: 1100px;
    margin: 10px auto;
    padding: 0 10px;
}

.upload-heading {
    margin-bottom: 25px;
}

.upload-heading h1 {
    font-size: 30px;
    margin-bottom: 8px;
}

.upload-heading p,
.muted {
    color: #927D88;
    line-height: 1.6;
}

.upload-card {
    background: #fff;
    padding: 30px;
    border-radius: 18px;
    border: 1px solid #F0DCE6;
    margin-bottom: 25px;
    box-shadow: 0 12px 35px rgba(126, 35, 75, .06);
}

.upload-card h2 {
    margin-bottom: 10px;
    color: #35212C;
    font-family: 'Manrope', sans-serif;
}

.upload-area {
    display: block;
    border: 2px dashed #E7A0BE;
    background: #FFF8FB;
    border-radius: 14px;
    padding: 45px 20px;
    text-align: center;
    cursor: pointer;
    transition: .2s;
}

.upload-area:hover {
    background: #FFF0F6;
    border-color: #9F2457;
}

.upload-icon {
    font-size: 42px;
    margin-bottom: 12px;
}

.upload-area h3 {
    margin-bottom: 8px;
    color: #35212C;
}

.upload-area p {
    color: #927D88;
    font-size: 14px;
}

.upload-area input {
    display: none;
}

.dataset-input {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #F0DCE6;
    border-radius: 10px;
    margin-top: 8px;
    margin-bottom: 20px;
    box-sizing: border-box;
    font-family: 'DM Sans', sans-serif;
    color: #35212C;
    outline: none;
}

.dataset-input:focus {
    border-color: #ED86B0;
    box-shadow: 0 0 0 3px rgba(237, 134, 176, .15);
}

.upload-btn {
    display: inline-block;
    background: linear-gradient(110deg, #A51D65, #D6538C);
    color: white;
    padding: 12px 25px;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    font-weight: 700;
    font-family: 'DM Sans', sans-serif;
    transition: .2s ease;
}

.upload-btn:hover {
    background: linear-gradient(110deg, #76183F, #A51D65);
    transform: translateY(-2px);
}

.file-name {
    margin-top: 15px;
    color: #9F2457;
    font-weight: 600;
    font-size: 13px;
}

.upload-alert {
    padding: 14px 16px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
}

.upload-success {
    background: #EAF8EF;
    color: #18733C;
    border: 1px solid #CDEBD6;
}

.upload-error {
    background: #FFF0F2;
    color: #B52F4C;
    border: 1px solid #F5CCD5;
}

.dataset-stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
    margin: 20px 0;
}

.stat-box {
    background: #FFF8FB;
    border: 1px solid #F0DCE6;
    padding: 22px;
    border-radius: 14px;
}

.stat-box p {
    color: #927D88;
    margin-bottom: 8px;
}

.stat-box h2 {
    color: #9F2457;
    font-size: 27px;
    margin: 0;
}

.stat-box span {
    color: #927D88;
    font-size: 12px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
    margin-top: 18px;
    border: 1px solid #F0DCE6;
    border-radius: 12px;
}

.dataset-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.dataset-table th,
.dataset-table td {
    padding: 14px;
    border-bottom: 1px solid #F0DCE6;
    text-align: left;
    font-size: 13px;
}

.dataset-table th {
    background: #FFF0F6;
    color: #9F2457;
    font-weight: 700;
}

.dataset-table td {
    color: #57434E;
}

.dataset-table tr:hover td {
    background: #FFF8FB;
}

.dataset-table tr:last-child td {
    border-bottom: none;
}

.format-info {
    margin-top: 18px;
    color: #927D88;
    font-size: 13px;
}

.muted {
    color: #927D88;
    font-size: 13px;
}

.delete-dataset-btn {
    background: #fff0f2;
    color: #c03959;
    border: 1px solid #f2c5d0;
    padding: 8px 15px;
    border-radius: 8px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.delete-dataset-btn:hover {
    background: #c03959;
    color: #fff;
}

/* RESPONSIVE */

@media (max-width: 768px) {
    .upload-page {
        padding-left: 18px;
        padding-right: 18px;
    }
}

@media (max-width: 650px) {

    .upload-card {
        padding: 18px;
    }

    .upload-heading h1 {
        font-size: 24px;
    }

    .dataset-stats {
        grid-template-columns: 1fr;
    }

    .upload-area {
        padding: 30px 15px;
    }
}


/* ==========================================
   UPLOAD DATASET - DARK MODE FIX
========================================== */

body[data-theme="dark"] .upload-page {
    color: #f5edf2 !important;
}

/* Main upload cards */
body[data-theme="dark"] .upload-page .upload-card {
    background: #25212a !important;
    color: #f5edf2 !important;
    border: 1px solid #403541 !important;
    box-shadow: 0 8px 25px rgba(0,0,0,0.2) !important;
}

/* Card headings */
body[data-theme="dark"] .upload-page .upload-card h2,
body[data-theme="dark"] .upload-page .upload-card h3,
body[data-theme="dark"] .upload-page .upload-card strong {
    color: #f5edf2 !important;
}

/* Dataset name label */
body[data-theme="dark"] .upload-page label {
    color: #e3dce5 !important;
}

/* Dataset name input */
body[data-theme="dark"] .upload-page .dataset-input {
    background: #302b35 !important;
    color: #ffffff !important;
    border: 1px solid #51404f !important;
}

body[data-theme="dark"] .upload-page .dataset-input::placeholder {
    color: #b9abb5 !important;
}

/* Drag and drop area */
body[data-theme="dark"] .upload-page .upload-area {
    background: #302b35 !important;
    border: 2px dashed #bd6489 !important;
}

body[data-theme="dark"] .upload-page .upload-area:hover {
    background: #39303b !important;
    border-color: #ed86b0 !important;
}

/* Upload instructions */
body[data-theme="dark"] .upload-page .upload-area h3 {
    color: #f5edf2 !important;
}

body[data-theme="dark"] .upload-page .upload-area p,
body[data-theme="dark"] .upload-page .format-info,
body[data-theme="dark"] .upload-page .muted {
    color: #b9abb5 !important;
}

/* Selected filename */
body[data-theme="dark"] .upload-page .file-name {
    color: #f5a5c6 !important;
}

/* Dataset statistics */
body[data-theme="dark"] .upload-page .stat-box {
    background: #302b35 !important;
    border-color: #51404f !important;
}

body[data-theme="dark"] .upload-page .stat-box p,
body[data-theme="dark"] .upload-page .stat-box span {
    color: #b9abb5 !important;
}

/* Dataset table */
body[data-theme="dark"] .upload-page .table-wrapper {
    background: #25212a !important;
    border-color: #403541 !important;
}

body[data-theme="dark"] .upload-page .dataset-table th {
    background: #38303b !important;
    color: #f5a5c6 !important;
    border-color: #51404f !important;
}

body[data-theme="dark"] .upload-page .dataset-table td {
    background: #25212a !important;
    color: #f5edf2 !important;
    border-color: #403541 !important;
}

body[data-theme="dark"] .upload-page .dataset-table tr:hover td {
    background: #39303b !important;
}

/* Keep pink upload buttons */
body[data-theme="dark"] .upload-page .upload-btn {
    color: #ffffff !important;
}

/* Delete button */
body[data-theme="dark"] .upload-page .delete-dataset-btn {
    background: #49303b !important;
    color: #f5a5c6 !important;
    border-color: #704256 !important;
}

body[data-theme="dark"] .upload-page .delete-dataset-btn:hover {
    background: #c03959 !important;
    color: #ffffff !important;
}


</style>

<!-- UPLOAD DATASET PAGE -->

<section class="upload-page">

    <div class="upload-heading">

        <p class="eyebrow">DATA MANAGEMENT</p>

        <h1>Upload Dataset</h1>

        <p>
            Upload your CSV or Excel files.
            CSV files will display a data preview after uploading.
        </p>

    </div>

    <?php if ($success): ?>

        <div class="upload-alert upload-success">
            <?= e($success) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="upload-alert upload-error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- CSV PREVIEW -->

    <?php if (!empty($previewData)): ?>

        <div class="upload-card">

            <h2>Dataset Information</h2>

            <p class="muted">
                Your CSV dataset has been processed successfully.
            </p>

            <div class="dataset-stats">

                <div class="stat-box">

                    <p>Total Records</p>

                    <h2>
                        <?= number_format($previewData['total_rows']) ?>
                    </h2>

                    <span>Rows</span>

                </div>

                <div class="stat-box">

                    <p>Total Columns</p>

                    <h2>
                        <?= number_format($previewData['total_columns']) ?>
                    </h2>

                    <span>Columns</span>

                </div>

            </div>

            <h2>Data Preview</h2>

            <p class="muted">
                Showing first
                <?= count($previewData['rows']) ?>
                of
                <?= number_format($previewData['total_rows']) ?>
                records.
            </p>

            <div class="table-wrapper">

                <table class="dataset-table">

                    <thead>
                        <tr>

                            <?php foreach ($previewData['headers'] as $header): ?>

                                <th><?= e($header) ?></th>

                            <?php endforeach; ?>

                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($previewData['rows'] as $row): ?>

                            <tr>

                                <?php foreach ($previewData['headers'] as $index => $header): ?>

                                    <td>
                                        <?= e($row[$index] ?? '') ?>
                                    </td>

                                <?php endforeach; ?>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </div>

    <?php endif; ?>

    <!-- UPLOAD FORM -->

    <div class="upload-card">

        <form
            action="data_upload.php"
            method="POST"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <label for="dataset_name">
                <strong>Dataset Name</strong>
            </label>

            <input
                type="text"
                id="dataset_name"
                name="dataset_name"
                class="dataset-input"
                placeholder="Example: Monthly Sales Data"
                maxlength="255"
            >

            <label class="upload-area" for="dataset_file">

                <div class="upload-icon">📁</div>

                <h3>Drag and drop your dataset here</h3>

                <p>or click below to browse files</p>

                <span class="upload-btn">Browse Files</span>

                <input
                    type="file"
                    id="dataset_file"
                    name="dataset_file"
                    accept=".csv,.xlsx,.xls"
                    required
                >

                <div class="file-name" id="fileName">
                    No file selected
                </div>

            </label>

            <p class="format-info">
                Supported formats: CSV, XLSX, XLS.
                Maximum file size: 10 MB.
            </p>

            <br>

            <button type="submit" class="upload-btn">
                Upload Dataset
            </button>

        </form>

    </div>

    <!-- UPLOADED DATASETS -->

    <div class="upload-card">

        <h2>Your Uploaded Datasets</h2>

        <p class="muted">
            Manage the datasets you have uploaded.
        </p>

        <?php if (empty($datasets)): ?>

            <p>No datasets uploaded yet.</p>

        <?php else: ?>

            <div class="table-wrapper">

                <table class="dataset-table">

                    <thead>

                        <tr>
                            <th>Dataset Name</th>
                            <th>File Name</th>
                            <th>Format</th>
                            <th>Total Records</th>
                            <th>Uploaded At</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($datasets as $dataset): ?>

                            <?php

                            $content = $dataset['content_data'];

                            $displayDatasetName =
                                $dataset['dataset_name']
                                ?? $content['dataset_name']
                                ?? pathinfo(
                                    $dataset['file_name'] ?? '',
                                    PATHINFO_FILENAME
                                );

                            $fileType =
                                $dataset['file_type']
                                ?? $content['file_type']
                                ?? pathinfo(
                                    $dataset['file_name'] ?? '',
                                    PATHINFO_EXTENSION
                                );

                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= e($displayDatasetName) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($dataset['file_name'] ?? '') ?>
                                </td>

                                <td>
                                    <?= strtoupper(e($fileType)) ?>
                                </td>

                                <td>
                                    <?= number_format(
                                        (int) ($dataset['row_count'] ?? 0)
                                    ) ?>
                                </td>

                                <td>
                                    <?= e($dataset['created_at'] ?? '') ?>
                                </td>

                                <td>

                                    <form
                                        method="POST"
                                        action="data_upload.php"
                                        onsubmit="return confirm('Are you sure you want to delete this dataset? This action cannot be undone.');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="delete_dataset_id"
                                            value="<?= (int) $dataset['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="delete-dataset-btn"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>

</section>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const fileInput = document.getElementById('dataset_file');
    const fileName = document.getElementById('fileName');

    if (fileInput && fileName) {

        fileInput.addEventListener('change', function () {

            fileName.textContent = this.files.length > 0
                ? 'Selected file: ' + this.files[0].name
                : 'No file selected';

        });

    }

});

</script>

<?php require __DIR__ . '/partials_footer.php'; ?>
