
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'Upload Dataset';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $type = $_POST['data_type'] ?? 'other';
    $allowed = ['sales_records', 'product_sales', 'monthly_revenue'];

    if (!in_array($type, $allowed, true)) {
        $errors[] = 'Please select a valid dataset type.';
    }

    if (
        empty($_FILES['dataset_file']) ||
        $_FILES['dataset_file']['error'] !== UPLOAD_ERR_OK
    ) {
        $errors[] = 'Please choose a CSV or Excel file to upload.';
    }

    if (!$errors) {
        $f = $_FILES['dataset_file'];

        if ($f['size'] > 5 * 1024 * 1024) {
            $errors[] = 'File size must not exceed 5 MB.';
        }

        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['csv', 'xlsx'], true)) {
            $errors[] = 'Only CSV and Excel (.xlsx) files are supported.';
        }

        $content = [];
        $rows = 0;

        if (!$errors) {
            try {
                // READ CSV FILE
                if ($ext === 'csv') {
                    $handle = fopen($f['tmp_name'], 'r');

                    if ($handle === false) {
                        throw new Exception('Unable to read CSV file.');
                    }

                    $headers = fgetcsv($handle);

                    if (!is_array($headers)) {
                        throw new Exception('The uploaded CSV file is empty.');
                    }

                    while (($row = fgetcsv($handle)) !== false) {
                        if (count(array_filter(
                            $row,
                            fn($v) => trim((string)$v) !== ''
                        )) === 0) {
                            continue;
                        }

                        $item = [];

                        foreach ($headers as $i => $header) {
                            $column = trim((string)$header);

                            if ($column === '') {
                                $column = 'Column ' . ($i + 1);
                            }

                            $item[$column] = trim((string)($row[$i] ?? ''));
                        }

                        $content[] = $item;
                        $rows++;
                    }

                    fclose($handle);
                }

                // READ EXCEL FILE
                if ($ext === 'xlsx') {
                    require_once __DIR__ . '/vendor/autoload.php';

                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load(
                        $f['tmp_name']
                    );

                    $sheet = $spreadsheet->getActiveSheet();

                    $excelRows = $sheet->toArray(
                        null,
                        true,
                        true,
                        false
                    );

                    if (empty($excelRows)) {
                        throw new Exception('The uploaded Excel file is empty.');
                    }

                    $headers = array_shift($excelRows);

                    foreach ($excelRows as $row) {
                        if (count(array_filter(
                            $row,
                            fn($v) => trim((string)$v) !== ''
                        )) === 0) {
                            continue;
                        }

                        $item = [];

                        foreach ($headers as $i => $header) {
                            $column = trim((string)$header);

                            if ($column === '') {
                                $column = 'Column ' . ($i + 1);
                            }

                            $item[$column] = trim(
                                (string)($row[$i] ?? '')
                            );
                        }

                        $content[] = $item;
                        $rows++;
                    }

                    $spreadsheet->disconnectWorksheets();
                }

                if ($rows === 0) {
                    throw new Exception('No readable data rows found in the file.');
                }

            } catch (Throwable $e) {
                $errors[] = 'Unable to read file: ' . $e->getMessage();
            }
        }

        // SAVE DATASET
        if (!$errors) {
            $folder = __DIR__ . '/uploads/datasets';

            if (!is_dir($folder)) {
                mkdir($folder, 0755, true);
            }

            $safeName = bin2hex(random_bytes(12)) . '.' . $ext;

            if (move_uploaded_file($f['tmp_name'], $folder . '/' . $safeName)) {

                $s = $pdo->prepare(
                    'INSERT INTO datasets
                    (user_id, file_name, data_type, row_count, source_type, content_json)
                    VALUES (?, ?, ?, ?, ?, ?)'
                );

                $s->execute([
                    $user['id'],
                    basename($f['name']),
                    $type,
                    $rows,
                    $ext,
                    json_encode(
                        $content,
                        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                    )
                ]);

                set_flash(
                    'success',
                    'Dataset uploaded successfully and added to Recent Datasets.'
                );

                redirect('dashboard.php');

            } else {
                $errors[] = 'Unable to save the uploaded file. Check the uploads folder permissions.';
            }
        }
    }
}

require 'partials_header.php';
?>



<link rel="stylesheet" href="assets/dashboard.css">

<div class="vizzy-shell">

    <aside class="side-nav">
        <a class="side-brand" href="dashboard.php">VIZZY<span>.</span></a>

        <div class="side-label">WORKSPACE</div>

        <a class="side-link" href="dashboard.php">⌂ Home</a>
        <a class="side-link" href="my_dashboards.php">▦ My Dashboards</a>
        <a class="side-link" href="templates.php">▧ Templates</a>
        <a class="side-link" href="google_sheets.php">↗ Google Sheets</a>
        <a class="side-link" href="recycle_bin.php">♲ Recycle Bin</a>
    </aside>

    <main class="dash-main">

        <div class="dash-topline">
            <div>
                <span class="crumb">WORKSPACE / DATASETS</span>
                <h1>Upload a dataset</h1>
                <p class="subheading">
                    Add your sales records, product sales or monthly revenue file.
                </p>
            </div>

            <a class="btn-outline" href="dashboard.php">← Back home</a>
        </div>

        <div class="upload-panel">

            <span class="eyebrow">DATA IMPORT</span>

            <h2>Bring your business data into VIZZY.</h2>

            <p>
                Upload a CSV or Excel file. The file will be saved in your
                workspace and listed under Recent Datasets.
            </p>

            <?php foreach ($errors as $err): ?>
                <div class="alert error"><?= e($err) ?></div>
            <?php endforeach; ?>

            <form method="post" enctype="multipart/form-data" class="upload-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <label for="data_type">Dataset category</label>

                <select id="data_type" name="data_type" required>
                    <option value="sales_records">Sales records</option>
                    <option value="product_sales">Product sales</option>
                    <option value="monthly_revenue">Monthly revenue</option>
                </select>

                <label for="dataset_file">Dataset file</label>

                <input
                    id="dataset_file"
                    name="dataset_file"
                    type="file"
                    accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    required
                >

                <small>
                    CSV or Excel (.xlsx) · Maximum 5 MB ·
                    First row is treated as the column header.
                </small>

                <button class="btn-primary" type="submit">
                    Upload dataset
                </button>

            </form>

        </div>

    </main>

</div>

<?php require 'partials_footer.php'; ?>
