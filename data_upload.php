
<?php
require_once 'config.php';

$user = require_login($pdo);

$pageTitle = 'Upload Dataset';

$success = '';
$error = '';
$previewData = null;

$allowedExtensions = ['csv', 'xlsx', 'xls'];
$maxFileSize = 10 * 1024 * 1024;


// ==========================================
// READ CSV DATASET
// ==========================================

function readCsvDataset($filePath)
{
    if (!file_exists($filePath)) {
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

    // Remove UTF-8 BOM
    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);

    $headers = array_map('trim', $headers);

    $rows = [];

    while (($row = fgetcsv($handle)) !== false) {

        // Skip empty rows
        if (count(array_filter($row, function ($value) {
            return trim((string)$value) !== '';
        })) === 0) {
            continue;
        }

        // Match row length with header length
        $row = array_slice(
            array_pad($row, count($headers), ''),
            0,
            count($headers)
        );

        $rows[] = $row;
    }

    fclose($handle);

    return [
        'headers' => $headers,
        'rows' => $rows,
        'total_rows' => count($rows),
        'total_columns' => count($headers)
    ];
}


// ==========================================
// PROCESS FILE UPLOAD
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $destination = null;

    try {

        verify_csrf();

        if (
            !isset($_FILES['dataset_file']) ||
            $_FILES['dataset_file']['error'] === UPLOAD_ERR_NO_FILE
        ) {
            throw new RuntimeException('Please select a file first.');
        }

        $file = $_FILES['dataset_file'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed. Please try again.');
        }

        if ($file['size'] > $maxFileSize) {
            throw new RuntimeException('File size must not exceed 10 MB.');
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

        // Validate MIME type
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);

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

        if (!in_array($mimeType, $allowedMimeTypes[$extension], true)) {
            throw new RuntimeException(
                'The uploaded file content does not match its extension.'
            );
        }

        // Dataset name
        $datasetName = trim($_POST['dataset_name'] ?? '');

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

        // Upload directory
        $uploadDirectory = __DIR__ . '/uploads/datasets/';

        if (!is_dir($uploadDirectory)) {
            if (!mkdir($uploadDirectory, 0775, true)) {
                throw new RuntimeException(
                    'Unable to create upload folder.'
                );
            }
        }

        if (!is_writable($uploadDirectory)) {
            throw new RuntimeException(
                'Upload folder is not writable.'
            );
        }

        // Generate unique filename
        $storedFilename = bin2hex(random_bytes(16)) . '.' . $extension;

        $destination = $uploadDirectory . $storedFilename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException(
                'Unable to save the uploaded file.'
            );
        }

        // Relative file path
        $filePath = 'uploads/datasets/' . $storedFilename;

        // Determine source type based on actual database enum
        $sourceType = ($extension === 'csv') ? 'csv' : 'excel';

        // Prepare dataset content
        $datasetContent = [
            'dataset_name' => $datasetName,
            'original_filename' => $originalName,
            'stored_filename' => $storedFilename,
            'file_path' => $filePath,
            'file_type' => $extension,
            'file_size' => $file['size'],
            'headers' => [],
            'rows' => []
        ];

        $rowCount = 0;

        // Read CSV content
        if ($extension === 'csv') {

            $previewData = readCsvDataset($destination);

            if ($previewData === null) {
                throw new RuntimeException(
                    'Unable to read CSV file. Please check your file.'
                );
            }

            $rowCount = $previewData['total_rows'];

            $datasetContent['headers'] = $previewData['headers'];
            $datasetContent['rows'] = $previewData['rows'];
        }

        // Encode content as JSON
        $contentJson = json_encode(
            $datasetContent,
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        if ($contentJson === false) {
            throw new RuntimeException(
                'Unable to process dataset content.'
            );
        }

        // ======================================
        // SAVE USING ACTUAL DATABASE COLUMNS
        // ======================================

        $stmt = $pdo->prepare("
           INSERT INTO datasets (
    user_id,
    file_name,
    dataset_name,
    original_filename,
    stored_filename,
    file_path,
    file_type,
    file_size
) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

       $stmt->execute([
    $user['id'],
    $originalName,
    $datasetName,
    $originalName,
    $storedFilename,
    $filePath,
    $extension,
    $file['size']
]);

        $success = 'Dataset uploaded successfully!';

    } catch (Throwable $e) {

        // Delete uploaded file if database save fails
        if ($destination && file_exists($destination)) {
            unlink($destination);
        }

        $error = $e->getMessage();
    }
}


// ==========================================
// GET USER DATASETS
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM datasets
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([$user['id']]);

$datasets = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Decode saved dataset information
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


// ==========================================
// PAGE HEADER
// ==========================================

require 'data_management_header.php';

?>


<style>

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

.upload-heading p {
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
    box-shadow: 0 7px 16px rgba(159, 36, 87, .18);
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
    min-width: 600px;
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

</style>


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
                    <h2><?= number_format($previewData['total_rows']) ?></h2>
                    <span>Rows</span>
                </div>

                <div class="stat-box">
                    <p>Total Columns</p>
                    <h2><?= number_format($previewData['total_columns']) ?></h2>
                    <span>Columns</span>
                </div>

            </div>

            <h2>Data Preview</h2>

            <p class="muted">
                Showing first 5 records.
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

                        <?php foreach (array_slice($previewData['rows'], 0, 5) as $row): ?>

                            <tr>

                                <?php foreach ($row as $value): ?>
                                    <td><?= e($value) ?></td>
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
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($datasets as $dataset): ?>

                            <?php
                            $content = $dataset['content_data'];

                            $datasetName = $content['dataset_name']
                                ?? pathinfo($dataset['file_name'], PATHINFO_FILENAME);

                            $fileType = $content['file_type']
                                ?? $dataset['source_type'];

                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= e($datasetName) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($dataset['file_name']) ?>
                                </td>

                                <td>
                                    <?= strtoupper(e($fileType)) ?>
                                </td>

                                <td>
                                    <?= number_format((int)$dataset['row_count']) ?>
                                </td>

                                <td>
                                    <?= e($dataset['created_at'] ?? '') ?>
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

            if (this.files.length > 0) {

                fileName.textContent =
                    'Selected file: ' + this.files[0].name;

            } else {

                fileName.textContent = 'No file selected';

            }

        });

    }

});

</script>


<?php require 'data_management_footer.php'; ?>
